<?php

namespace App\Modules\ERP\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\ERP\Support\ResourceCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Generic list/show/create/update/delete/transition/cancel behaviour driven by ResourceCatalog definitions.
 * Masters soft-delete; documents are numbered, edited only while in an editable status and cancelled rather than deleted.
 */
class ResourceService
{
    public function __construct(private AuditLogger $audit, private DocumentNumberService $numbers, private DocumentRules $rules) {}

    /**
     * @return array<string, mixed>
     */
    public function definition(string $key): array
    {
        return ResourceCatalog::find($key) ?? throw new NotFoundHttpException("Unknown ERP resource [{$key}].");
    }

    /**
     * Validation rules for a resource write, built from the field definitions.
     *
     * @param  array<string, mixed>  $def
     * @return array<string, mixed>
     */
    public function validationRules(array $def, bool $creating, ?int $id = null): array
    {
        $rules = $this->fieldRules($def['fields'], $def['table'], $creating, $id, $def['mode'] === 'master');

        if ($def['lines'] !== null) {
            $rules['lines'] = [$creating ? 'required' : 'sometimes', 'array', 'min:1', 'max:500'];

            foreach ($this->fieldRules($def['lines']['fields'], $def['lines']['table'], true, null, false) as $name => $fieldRules) {
                $rules["lines.*.{$name}"] = $fieldRules;
            }
        }

        return $rules;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private function fieldRules(array $fields, string $table, bool $creating, ?int $id, bool $softDeletes): array
    {
        $rules = [];

        foreach ($fields as $field) {
            if (! empty($field['readonly'])) {
                continue;
            }

            $hasDefault = ($field['default'] ?? null) !== null && $field['type'] === 'select';
            $presence = $field['required'] && $creating && ! $hasDefault ? 'required' : ($field['required'] ? 'sometimes' : 'nullable');
            $type = match ($field['type']) {
                'text' => ['string', 'max:'.($field['max'] ?? 190)],
                'textarea' => ['string', 'max:'.($field['max'] ?? 3000)],
                'number' => array_filter(['numeric', isset($field['min']) ? 'min:'.$field['min'] : null, isset($field['max']) ? 'max:'.$field['max'] : null, 'max:999999999999']),
                'integer' => array_filter(['integer', isset($field['min']) ? 'min:'.$field['min'] : null, isset($field['max']) ? 'max:'.$field['max'] : null]),
                'date' => ['date'],
                'datetime-local' => ['date'],
                'select' => [Rule::in($field['choices'])],
                'lookup' => ['integer', Rule::exists(ResourceCatalog::find($field['lookup'])['table'] ?? $table, 'id')],
                'checkbox' => ['boolean'],
                'json' => ['array'],
                default => [],
            };

            if (! empty($field['unique'])) {
                $unique = Rule::unique($table, $field['name'])->ignore($id);
                $type[] = $softDeletes ? $unique->whereNull('deleted_at') : $unique;
            }

            $rules[$field['name']] = [$presence, ...$type];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function paginate(string $key, array $params): array
    {
        $def = $this->definition($key);
        $perPage = min(max((int) ($params['per_page'] ?? 25), 1), 100);
        $query = $this->baseQuery($def);

        if (filled($params['search'] ?? null)) {
            $search = '%'.addcslashes(trim((string) $params['search']), '%_\\').'%';
            $query->where(function ($nested) use ($def, $search): void {
                foreach ($def['search'] as $column) {
                    $nested->orWhere("{$def['table']}.{$column}", 'like', $search);
                }
            });
        }

        $filters = array_merge($def['filters'], $def['plant'] ? ['plant_id'] : []);

        foreach ($filters as $column) {
            if (isset($params[$column]) && $params[$column] !== '') {
                $query->where("{$def['table']}.{$column}", $params[$column]);
            }
        }

        if (isset($params['is_active']) && $params['is_active'] !== '' && $def['mode'] === 'master') {
            $query->where("{$def['table']}.is_active", filter_var($params['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        foreach (['from' => '>=', 'to' => '<='] as $param => $operator) {
            $column = $this->dateColumn($def);

            if ($column !== null && filled($params[$param] ?? null)) {
                $query->whereDate("{$def['table']}.{$column}", $operator, $params[$param]);
            }
        }

        $page = $query->orderBy("{$def['table']}.{$def['order'][0]}", $def['order'][1])->orderByDesc("{$def['table']}.id")->paginate($perPage);
        $rows = $this->decorate($def['fields'], collect($page->items())->map(fn (object $row): array => $this->normalise($def['fields'], (array) $row)));

        return ['data' => $rows->all(), 'meta' => ['total' => $page->total(), 'last_page' => $page->lastPage(), 'current_page' => $page->currentPage(), 'per_page' => $perPage]];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(string $key, int $id, ?User $actor = null): array
    {
        $def = $this->definition($key);
        $row = $this->baseQuery($def)->where("{$def['table']}.id", $id)->first() ?? throw new NotFoundHttpException(ucfirst($def['singular']).' not found.');
        $data = $this->decorate($def['fields'], collect([$this->normalise($def['fields'], (array) $row)]))->first();

        if ($def['lines'] !== null) {
            $lines = DB::table($def['lines']['table'])->where($def['lines']['fk'], $id)->orderBy('id')->get()->map(fn (object $line): array => $this->normalise($def['lines']['fields'], (array) $line));
            $data['lines'] = $this->decorate($def['lines']['fields'], $lines)->all();
        }

        if ($actor !== null) {
            $data['allowed_transitions'] = collect($def['transitions'][$row->status ?? ''] ?? [])->filter(fn (string $permission): bool => $actor->hasPermissionTo("erp.{$key}.{$permission}"))->keys()->values()->all();
            $data['can_edit'] = $this->isEditable($def, $row);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(string $key, array $data, User $actor): array
    {
        $def = $this->definition($key);
        $this->assertWritable($def);

        try {
            $id = DB::transaction(function () use ($def, $key, $data, $actor): int {
                $header = $this->withPlant($this->writable($def['table'], $def['fields'], $data, true));

                if ($def['mode'] === 'document') {
                    $header['status'] = $def['statuses'][0] ?? 'draft';

                    if ($def['number'] !== null) {
                        $header[$def['number']['column']] = $this->numbers->next($def['number']['prefix'], $header['plant_id'] ?? null);
                    }
                }

                $header = $this->rules->prepareHeader($key, $header, null);
                $now = now();
                $id = (int) DB::table($def['table'])->insertGetId($header + ['created_by' => $actor->getKey(), 'updated_by' => $actor->getKey(), 'created_at' => $now, 'updated_at' => $now]);

                if ($def['lines'] !== null) {
                    $this->replaceLines($def, $key, $id, $data['lines'] ?? []);
                }

                $this->rules->afterSave($key, $id);

                if ($key === 'receipts' && ! empty($header['invoice_id'])) {
                    $this->applyReceiptToInvoice((int) $header['invoice_id'], (float) $header['amount']);
                }

                $this->audit->record($actor, "erp.{$key}.created", null, [], ['id' => $id] + $header, ['resource' => $key]);

                return $id;
            });
        } catch (QueryException $exception) {
            $this->rethrowDuplicate($exception);
        }

        return $this->show($key, $id, $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(string $key, int $id, array $data, User $actor): array
    {
        $def = $this->definition($key);
        $this->assertWritable($def);
        $existing = DB::table($def['table'])->where('id', $id)->first() ?? throw new NotFoundHttpException(ucfirst($def['singular']).' not found.');

        if ($def['no_update']) {
            throw ValidationException::withMessages(['status' => "A {$def['singular']} cannot be edited once posted; cancel it and raise a new one."]);
        }

        if ($def['mode'] === 'document' && ! $this->isEditable($def, $existing)) {
            throw ValidationException::withMessages(['status' => ucfirst($def['singular'])." in status '{$existing->status}' can no longer be edited."]);
        }

        try {
            DB::transaction(function () use ($def, $key, $id, $data, $actor, $existing): void {
                $header = $this->rules->prepareHeader($key, $this->withPlant($this->writable($def['table'], $def['fields'], $data)), $existing);

                if ($header !== []) {
                    DB::table($def['table'])->where('id', $id)->update($header + ['updated_by' => $actor->getKey(), 'updated_at' => now()]);
                }

                if ($def['lines'] !== null && array_key_exists('lines', $data)) {
                    $this->replaceLines($def, $key, $id, $data['lines']);
                }

                $this->rules->afterSave($key, $id);
                $this->audit->record($actor, "erp.{$key}.updated", null, (array) $existing, $header, ['resource' => $key, 'id' => $id]);
            });
        } catch (QueryException $exception) {
            $this->rethrowDuplicate($exception);
        }

        return $this->show($key, $id, $actor);
    }

    public function delete(string $key, int $id, User $actor): void
    {
        $def = $this->definition($key);

        if ($def['mode'] !== 'master') {
            throw ValidationException::withMessages(['resource' => 'Only master data can be deleted; cancel transactions instead.']);
        }

        $row = DB::table($def['table'])->where('id', $id)->whereNull('deleted_at')->first() ?? throw new NotFoundHttpException(ucfirst($def['singular']).' not found.');

        DB::transaction(function () use ($def, $key, $id, $actor, $row): void {
            DB::table($def['table'])->where('id', $id)->update(['deleted_at' => now(), 'is_active' => false, 'updated_by' => $actor->getKey()]);
            $this->audit->record($actor, "erp.{$key}.deleted", null, (array) $row, [], ['resource' => $key, 'id' => $id]);
        });
    }

    /**
     * Moves a document along its configured status flow.
     *
     * @return array<string, mixed>
     */
    public function transition(string $key, int $id, string $to, User $actor): array
    {
        $def = $this->definition($key);
        $row = DB::table($def['table'])->where('id', $id)->first() ?? throw new NotFoundHttpException(ucfirst($def['singular']).' not found.');
        $permission = $def['transitions'][$row->status][$to] ?? null;

        if ($permission === null) {
            throw ValidationException::withMessages(['status' => "A {$def['singular']} cannot move from '{$row->status}' to '{$to}'."]);
        }

        abort_unless($actor->hasPermissionTo("erp.{$key}.{$permission}"), 403, 'You are not allowed to perform this status change.');

        if ($key === 'purchase-bills' && $to === 'approved') {
            app(PurchaseBillService::class)->assertMatched($id);
        }

        DB::transaction(function () use ($def, $key, $id, $to, $actor, $row): void {
            DB::table($def['table'])->where('id', $id)->update(['status' => $to, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->record($actor, "erp.{$key}.status-changed", null, ['status' => $row->status], ['status' => $to], ['resource' => $key, 'id' => $id]);
        });

        return $this->show($key, $id, $actor);
    }

    /**
     * Generic cancel for documents that post nothing; posting documents have their own cancel in the workflow services.
     *
     * @return array<string, mixed>
     */
    public function cancel(string $key, int $id, User $actor): array
    {
        $def = $this->definition($key);
        $row = DB::table($def['table'])->where('id', $id)->first() ?? throw new NotFoundHttpException(ucfirst($def['singular']).' not found.');

        if ($def['mode'] !== 'document' || ! in_array('cancelled', $def['statuses'], true)) {
            throw ValidationException::withMessages(['status' => 'This record cannot be cancelled.']);
        }

        if ($row->status === 'cancelled') {
            throw ValidationException::withMessages(['status' => 'Already cancelled.']);
        }

        $this->guardCancel($key, $row);

        DB::transaction(function () use ($def, $key, $id, $actor, $row): void {
            DB::table($def['table'])->where('id', $id)->update(['status' => 'cancelled', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->afterCancel($key, $row);
            $this->audit->record($actor, "erp.{$key}.cancelled", null, ['status' => $row->status], ['status' => 'cancelled'], ['resource' => $key, 'id' => $id]);
        });

        return $this->show($key, $id, $actor);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return list<array{id: int, label: string}>
     */
    public function lookup(string $key, array $params): array
    {
        $def = $this->definition($key);
        $table = $def['table'];
        $columns = array_values(array_unique(['id', ...$def['label']]));

        $query = DB::table($table)->select($columns)
            ->when(Schema::hasColumn($table, 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->when($def['mode'] === 'master' && Schema::hasColumn($table, 'is_active') && empty($params['ids']), fn ($q) => $q->where('is_active', true));

        if (filled($params['ids'] ?? null)) {
            $query->whereIn('id', array_map('intval', (array) $params['ids']));
        }

        if (filled($params['search'] ?? null)) {
            $search = '%'.addcslashes(trim((string) $params['search']), '%_\\').'%';
            $query->where(fn ($nested) => collect($def['label'])->reject(fn (string $c): bool => $c === 'id')->each(fn (string $column) => $nested->orWhere($column, 'like', $search)));
        }

        foreach ((array) ($params['filter'] ?? []) as $column => $value) {
            if (in_array($column, ['type', 'kind', 'stage', 'status', 'item_group_id', 'bag_spec_id', 'sales_order_id', 'customer_id', 'approval_status'], true) && Schema::hasColumn($table, $column) && $value !== '') {
                $query->where($column, $value);
            }
        }

        return $query->orderBy($def['label'][0])->limit(100)->get()->map(fn (object $row): array => ['id' => (int) $row->id, 'label' => $this->labelOf($def['label'], (array) $row)])->all();
    }

    /**
     * Form metadata for the generic frontend manager.
     *
     * @return array<string, mixed>
     */
    public function meta(string $key): array
    {
        $def = $this->definition($key);
        $clean = fn (array $fields): array => array_values(array_filter($fields, fn (array $field): bool => empty($field['hidden'])));

        return [
            'key' => $def['key'], 'module' => $def['module'], 'mode' => $def['mode'], 'title' => $def['title'], 'singular' => $def['singular'], 'fields' => $clean($def['fields']),
            'columns' => $def['columns'], 'filters' => $def['filters'], 'statuses' => $def['statuses'], 'transitions' => $def['transitions'], 'actions' => $def['actions'],
            'lines' => $def['lines'] === null ? null : ['fields' => $clean($def['lines']['fields'])], 'writes' => $def['writes'], 'no_update' => $def['no_update'], 'editable' => $def['editable'],
            'search' => $def['search'] !== [], 'plant' => $def['plant'],
        ];
    }

    /**
     * @param  array<string, mixed>  $def
     */
    private function baseQuery(array $def): Builder
    {
        return DB::table($def['table'])->select("{$def['table']}.*")->when(
            Schema::hasColumn($def['table'], 'deleted_at'),
            fn ($query) => $query->whereNull("{$def['table']}.deleted_at"),
        );
    }

    /**
     * @param  array<string, mixed>  $def
     */
    private function dateColumn(array $def): ?string
    {
        foreach (['invoice_date', 'so_date', 'quote_date', 'po_date', 'grn_date', 'entry_date', 'receipt_date', 'indent_date', 'dispatch_date', 'job_date', 'price_date', 'posted_at'] as $column) {
            if (collect($def['fields'])->contains('name', $column) || $column === 'posted_at' && $def['table'] === 'erp_stock_ledger') {
                return $column;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $def
     */
    private function isEditable(array $def, object $row): bool
    {
        return $def['mode'] === 'master' || (! $def['no_update'] && in_array($row->status ?? '', $def['editable'], true));
    }

    /**
     * @param  array<string, mixed>  $def
     */
    private function assertWritable(array $def): void
    {
        if (! $def['writes']) {
            throw ValidationException::withMessages(['resource' => "{$def['title']} are created by their workflow and cannot be written directly."]);
        }
    }

    /**
     * Blank values for NOT NULL columns are left out, so a new row gets the column default and an edit keeps the stored value.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function writable(string $table, array $fields, array $data, bool $applyDefaults = false): array
    {
        $result = [];
        $notNullable = collect(Schema::getColumns($table))->reject(fn (array $column): bool => $column['nullable'])->pluck('name')->flip();

        if ($applyDefaults) {
            foreach ($fields as $field) {
                if (($field['default'] ?? null) !== null && $field['type'] === 'select' && empty($data[$field['name']])) {
                    $data[$field['name']] = $field['default'];
                }
            }
        }

        foreach ($fields as $field) {
            if (! empty($field['readonly']) || ! array_key_exists($field['name'], $data)) {
                continue;
            }

            $value = $data[$field['name']];

            if ($field['type'] === 'json') {
                $value = $value === null ? null : json_encode($value);
            } elseif ($field['type'] === 'checkbox') {
                $value = (bool) $value;
            } elseif ($value === '') {
                $value = null;
            } elseif (! empty($field['upper']) && is_string($value)) {
                $value = strtoupper(trim($value));
            }

            if ($value === null && $notNullable->has($field['name'])) {
                continue;
            }

            $result[$field['name']] = $value;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $header
     * @return array<string, mixed>
     */
    private function withPlant(array $header): array
    {
        if (! empty($header['plant_id'])) {
            $header['company_id'] = DB::table('hrms_branches')->where('id', $header['plant_id'])->value('company_id');
        }

        return $header;
    }

    /**
     * @param  array<string, mixed>  $def
     * @param  list<array<string, mixed>>  $lines
     */
    private function replaceLines(array $def, string $key, int $id, array $lines): void
    {
        DB::table($def['lines']['table'])->where($def['lines']['fk'], $id)->delete();
        $now = now();

        foreach ($lines as $line) {
            $prepared = $this->rules->prepareLine($key, $line);
            $row = $this->writable($def['lines']['table'], $def['lines']['fields'], $prepared, true);

            foreach ($def['lines']['fields'] as $field) {
                if (! empty($field['readonly']) && array_key_exists($field['name'], $prepared)) {
                    $row[$field['name']] = $prepared[$field['name']];
                }
            }

            DB::table($def['lines']['table'])->insert($row + [$def['lines']['fk'] => $id, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalise(array $fields, array $row): array
    {
        foreach ($fields as $field) {
            $name = $field['name'];

            if (! array_key_exists($name, $row) || $row[$name] === null) {
                continue;
            }

            if ($field['type'] === 'json' && is_string($row[$name])) {
                $row[$name] = json_decode($row[$name], true);
            } elseif ($field['type'] === 'checkbox') {
                $row[$name] = (bool) $row[$name];
            }
        }

        foreach (['balance_flag', 'is_active', 'gsm_alert', 'shortage_flag'] as $flag) {
            if (array_key_exists($flag, $row)) {
                $row[$flag] = (bool) $row[$flag];
            }
        }

        return $row;
    }

    /**
     * Adds `<field>_label` next to every lookup field so lists show names instead of ids.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function decorate(array $fields, Collection $rows): Collection
    {
        foreach ($fields as $field) {
            if ($field['type'] !== 'lookup') {
                continue;
            }

            $target = ResourceCatalog::find($field['lookup']);
            $ids = $rows->pluck($field['name'])->filter()->unique()->values();

            if ($target === null || $ids->isEmpty()) {
                continue;
            }

            $columns = array_values(array_unique(['id', ...$target['label']]));
            $labels = DB::table($target['table'])->whereIn('id', $ids)->get($columns)->mapWithKeys(fn (object $row): array => [$row->id => $this->labelOf($target['label'], (array) $row)]);
            $rows = $rows->map(function (array $row) use ($field, $labels): array {
                $row["{$field['name']}_label"] = $labels[$row[$field['name']] ?? null] ?? null;

                return $row;
            });
        }

        return $rows;
    }

    /**
     * @param  list<string>  $columns
     * @param  array<string, mixed>  $row
     */
    private function labelOf(array $columns, array $row): string
    {
        if ($columns === ['id']) {
            return '#'.$row['id'];
        }

        return collect(Arr::only($row, $columns))->filter(fn (mixed $value): bool => $value !== null && $value !== '')->implode(' - ') ?: '#'.$row['id'];
    }

    private function rethrowDuplicate(QueryException $exception): never
    {
        if (in_array($exception->getCode(), ['23000', 23000, '23505'], true) && str_contains(strtolower($exception->getMessage()), 'unique')
            || str_contains(strtolower($exception->getMessage()), 'duplicate entry')) {
            throw ValidationException::withMessages(['code' => 'A record with the same unique values already exists.']);
        }

        throw $exception;
    }

    private function guardCancel(string $key, object $row): void
    {
        $blocked = match ($key) {
            'sales-orders' => DB::table('erp_sales_order_lines')->where('sales_order_id', $row->id)->where('dispatched_bags', '>', 0)->exists()
                || DB::table('erp_work_orders')->join('erp_sales_order_lines', 'erp_sales_order_lines.id', '=', 'erp_work_orders.sales_order_line_id')
                    ->where('erp_sales_order_lines.sales_order_id', $row->id)->whereIn('erp_work_orders.status', ['in_progress', 'completed'])->exists()
                    ? 'The order already has dispatches or work in progress; close it short instead.' : null,
            'work-orders' => DB::table('erp_production_entries')->where('work_order_id', $row->id)->where('status', 'verified')->exists() ? 'The work order has verified production; close it short instead.' : null,
            'purchase-orders' => DB::table('erp_po_lines')->where('purchase_order_id', $row->id)->where('received_qty', '>', 0)->exists() ? 'The order is already (partly) received; close it short instead.' : null,
            'receipts' => null,
            default => null,
        };

        if ($blocked !== null) {
            throw ValidationException::withMessages(['status' => $blocked]);
        }
    }

    private function afterCancel(string $key, object $row): void
    {
        if ($key === 'receipts' && $row->invoice_id !== null) {
            $this->applyReceiptToInvoice((int) $row->invoice_id, -(float) $row->amount);
        }
    }

    /**
     * Adds (or with a negative amount removes) a receipt amount on an invoice and refreshes its payment status.
     */
    public function applyReceiptToInvoice(int $invoiceId, float $amount): void
    {
        $invoice = DB::table('erp_invoices')->where('id', $invoiceId)->lockForUpdate()->first();

        if ($invoice === null) {
            return;
        }

        $paid = max(0, round((float) $invoice->paid_amount + $amount, 2));
        $status = $invoice->status === 'cancelled' ? 'cancelled' : ($paid >= (float) $invoice->total_amount - 0.005 && (float) $invoice->total_amount > 0 ? 'paid' : ($paid > 0 ? 'partly_paid' : ($invoice->irn ? 'einvoiced' : 'draft')));

        DB::table('erp_invoices')->where('id', $invoiceId)->update(['paid_amount' => $paid, 'status' => $status, 'updated_at' => now()]);
    }
}
