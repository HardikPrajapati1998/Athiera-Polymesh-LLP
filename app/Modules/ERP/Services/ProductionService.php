<?php

namespace App\Modules\ERP\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Shift-wise, machine-wise production entry for extrusion, weaving, stitching and packing.
 *
 * Saving an entry records what was consumed and produced; stock is posted only when a supervisor verifies it (the posting point).
 * Each stage consumes the previous stage's output by identity (lot, bobbin, roll, stitched batch) so consumption_links can trace a bale back to its granule lots.
 */
class ProductionService
{
    /** Allowed input type and produced output per stage. */
    private const FLOW = [
        'extrusion' => ['input' => 'lot', 'output' => 'bobbins'],
        'weaving' => ['input' => 'bobbin', 'output' => 'rolls'],
        'stitching' => ['input' => 'roll', 'output' => 'stitched'],
        'packing' => ['input' => 'stitched', 'output' => 'bales'],
    ];

    /** Variance between input and output + wastage above this share of input is flagged on the stage material balance. */
    private const BALANCE_TOLERANCE = 0.02;

    public function __construct(private StockService $stock, private DocumentNumberService $numbers, private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{id: int, duplicate: bool}
     */
    public function create(array $data, User $actor): array
    {
        if (filled($data['idempotency_key'] ?? null)) {
            $existing = DB::table('erp_production_entries')->where('idempotency_key', $data['idempotency_key'])->value('id');

            if ($existing !== null) {
                return ['id' => (int) $existing, 'duplicate' => true];
            }
        }

        $id = DB::transaction(function () use ($data, $actor): int {
            $order = $this->workOrder((int) $data['work_order_id']);
            $this->assertEntryAllowed($order);

            $id = (int) DB::table('erp_production_entries')->insertGetId([
                'entry_no' => $this->numbers->next('PE', $order->plant_id), 'status' => 'draft', 'work_order_id' => $order->id, 'plant_id' => $order->plant_id, 'company_id' => $order->company_id,
                'machine_id' => $data['machine_id'] ?? $order->machine_id, 'shift_id' => $data['shift_id'] ?? null, 'operator_id' => $data['operator_id'] ?? null, 'entry_date' => $data['entry_date'],
                'run_minutes' => $data['run_minutes'] ?? 0, 'downtime_minutes' => $data['downtime_minutes'] ?? 0, 'remarks' => $data['remarks'] ?? null, 'idempotency_key' => $data['idempotency_key'] ?? null,
                'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            $this->saveChildren($id, $order, $data);
            $this->audit->record($actor, 'erp.production-entries.created', null, [], ['id' => $id, 'work_order_id' => $order->id], ['resource' => 'production-entries']);

            return $id;
        });

        return ['id' => $id, 'duplicate' => false];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(int $id, array $data, User $actor): void
    {
        DB::transaction(function () use ($id, $data, $actor): void {
            $entry = $this->entry($id);

            if ($entry->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Only draft entries can be edited.']);
            }

            $order = $this->workOrder($entry->work_order_id);
            $this->clearChildren($id);
            DB::table('erp_production_entries')->where('id', $id)->update([
                'machine_id' => $data['machine_id'] ?? $entry->machine_id, 'shift_id' => $data['shift_id'] ?? $entry->shift_id, 'operator_id' => $data['operator_id'] ?? $entry->operator_id,
                'entry_date' => $data['entry_date'] ?? $entry->entry_date, 'run_minutes' => $data['run_minutes'] ?? $entry->run_minutes, 'downtime_minutes' => $data['downtime_minutes'] ?? $entry->downtime_minutes,
                'remarks' => $data['remarks'] ?? $entry->remarks, 'updated_by' => $actor->getKey(), 'updated_at' => now(),
            ]);
            $this->saveChildren($id, $order, $data);
            $this->audit->record($actor, 'erp.production-entries.updated', null, [], ['id' => $id], ['resource' => 'production-entries']);
        });
    }

    public function submit(int $id, User $actor): void
    {
        $entry = $this->entry($id);

        if ($entry->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only a draft entry can be submitted.']);
        }

        DB::table('erp_production_entries')->where('id', $id)->update(['status' => 'submitted', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
    }

    /**
     * Verification posts stock: consumed inputs go out, produced outputs come in, wastage reaches the scrap store.
     */
    public function verify(int $id, User $actor): void
    {
        DB::transaction(function () use ($id, $actor): void {
            $entry = $this->entry($id);

            if (! in_array($entry->status, ['draft', 'submitted'], true)) {
                throw ValidationException::withMessages(['status' => "An entry in status '{$entry->status}' cannot be verified."]);
            }

            $order = $this->workOrder($entry->work_order_id);
            $this->assertEntryAllowed($order);
            $spec = DB::table('erp_bag_specs')->where('id', $order->bag_spec_id)->first();
            $stage = $order->stage;
            $inputs = DB::table('erp_production_inputs')->where('production_entry_id', $id)->get();

            if ($inputs->isEmpty()) {
                throw ValidationException::withMessages(['inputs' => 'Record the material consumed before verifying.']);
            }

            $base = ['txn_type' => 'production', 'txn_id' => $id, 'plant_id' => $entry->plant_id];

            foreach ($inputs as $input) {
                $this->consume($stage, $input, $entry, $base);
            }

            $outputs = $this->produce($stage, $order, $spec, $entry, $base);
            $this->postWastage($id, $base);
            $this->linkConsumption($id, $inputs, $outputs);

            DB::table('erp_production_entries')->where('id', $id)->update(['status' => 'verified', 'verified_by' => $actor->getKey(), 'verified_at' => now(), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            DB::table('erp_work_orders')->where('id', $order->id)->update([
                'produced_qty' => DB::raw('produced_qty + '.$this->producedQty($order->planned_uom, $entry)),
                'status' => in_array($order->status, ['released', 'planned'], true) ? 'in_progress' : $order->status, 'updated_at' => now(),
            ]);

            if ($order->sales_order_line_id !== null) {
                DB::table('erp_sales_orders')->whereIn('id', DB::table('erp_sales_order_lines')->where('id', $order->sales_order_line_id)->select('sales_order_id'))->where('status', 'confirmed')->update(['status' => 'in_production', 'updated_at' => now()]);
            }

            $this->audit->record($actor, 'erp.production-entries.verified', null, ['status' => $entry->status], ['status' => 'verified'], ['id' => $id]);
        });
    }

    /**
     * Cancels an entry; a verified entry has its stock reversed provided nothing downstream has used its output yet.
     */
    public function cancel(int $id, User $actor): void
    {
        DB::transaction(function () use ($id, $actor): void {
            $entry = $this->entry($id);

            if ($entry->status === 'cancelled') {
                throw ValidationException::withMessages(['status' => 'The entry is already cancelled.']);
            }

            if ($entry->status === 'verified') {
                $order = $this->workOrder($entry->work_order_id);
                $this->assertOutputsUnused($id);
                $this->stock->reverse('production', $id, "Cancelled production entry {$entry->entry_no}");

                DB::table('erp_bobbins')->where('consumed_in_entry_id', $id)->update(['status' => 'in_stock', 'consumed_in_entry_id' => null]);
                DB::table('erp_fabric_rolls')->where('consumed_in_entry_id', $id)->update(['status' => 'in_stock', 'consumed_in_entry_id' => null]);
                DB::table('erp_consumption_links')->where(function ($query) use ($id): void {
                    $query->where(fn ($q) => $q->where('output_type', 'bobbin')->whereIn('output_id', DB::table('erp_bobbins')->where('production_entry_id', $id)->select('id')))
                        ->orWhere(fn ($q) => $q->where('output_type', 'roll')->whereIn('output_id', DB::table('erp_fabric_rolls')->where('production_entry_id', $id)->select('id')))
                        ->orWhere(fn ($q) => $q->where('output_type', 'bale')->whereIn('output_id', DB::table('erp_bales')->where('production_entry_id', $id)->select('id')))
                        ->orWhere(fn ($q) => $q->where('output_type', 'stitched')->where('output_id', $id));
                })->delete();
                DB::table('erp_work_orders')->where('id', $order->id)->update(['produced_qty' => max(0, round((float) $order->produced_qty - $this->producedQty($order->planned_uom, $entry), 3)), 'updated_at' => now()]);
            }

            foreach (['erp_bobbins', 'erp_fabric_rolls', 'erp_bales'] as $table) {
                DB::table($table)->where('production_entry_id', $id)->update(['status' => 'cancelled']);
            }

            DB::table('erp_production_entries')->where('id', $id)->update(['status' => 'cancelled', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->record($actor, 'erp.production-entries.cancelled', null, ['status' => $entry->status], ['status' => 'cancelled'], ['id' => $id]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function show(int $id): array
    {
        $entry = $this->entry($id);
        $detail = fn (string $table, string $fk = 'production_entry_id'): array => DB::table($table)->where($fk, $id)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();

        return (array) $entry + [
            'work_order' => (array) DB::table('erp_work_orders')->where('id', $entry->work_order_id)->first(['id', 'wo_no', 'stage', 'bag_spec_id', 'planned_uom']),
            'inputs' => $detail('erp_production_inputs'), 'bobbins' => $detail('erp_bobbins'), 'rolls' => $detail('erp_fabric_rolls'), 'bales' => $detail('erp_bales'),
            'wastages' => $detail('erp_wastage_entries'), 'batch' => (array) (DB::table('erp_extrusion_batches')->where('production_entry_id', $id)->first() ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveChildren(int $id, object $order, array $data): void
    {
        $stage = $order->stage;
        $flow = self::FLOW[$stage];
        $now = now();
        $entry = $this->entry($id);
        $inputKg = 0.0;
        $outputKg = 0.0;
        $outputPcs = 0.0;
        $outputMeters = 0.0;

        foreach ($data['inputs'] ?? [] as $input) {
            if ($input['type'] !== $flow['input']) {
                throw ValidationException::withMessages(['inputs' => ucfirst($stage)." consumes '{$flow['input']}' inputs, '{$input['type']}' given."]);
            }

            [$itemId, $kg, $pcs] = $this->resolveInput($input);
            $inputKg += $kg;
            DB::table('erp_production_inputs')->insert(['production_entry_id' => $id, 'input_type' => $input['type'], 'input_id' => $input['id'], 'item_id' => $itemId, 'qty_kg' => $kg, 'qty_pcs' => $pcs, 'created_at' => $now, 'updated_at' => $now]);
        }

        if (empty($data['inputs'])) {
            throw ValidationException::withMessages(['inputs' => 'At least one input is required.']);
        }

        $itemId = null;

        if ($flow['output'] === 'bobbins') {
            $itemId = $order->output_item_id ?? $this->stock->wipItemId('tape_bobbin');

            foreach (array_values($data['bobbins'] ?? []) as $index => $bobbin) {
                $outputKg += (float) $bobbin['net_kg'];
                DB::table('erp_bobbins')->insert([
                    'bobbin_no' => $bobbin['bobbin_no'] ?? sprintf('%s/B%02d', $entry->entry_no, $index + 1), 'production_entry_id' => $id, 'item_id' => $itemId, 'net_kg' => $bobbin['net_kg'],
                    'denier' => $bobbin['denier'] ?? null, 'tape_width_mm' => $bobbin['tape_width_mm'] ?? null, 'colour' => $bobbin['colour'] ?? null, 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        if ($flow['output'] === 'rolls') {
            $itemId = $order->output_item_id ?? $this->stock->wipItemId('fabric_roll');
            $spec = DB::table('erp_bag_specs')->where('id', $order->bag_spec_id)->first();
            $expectedGpm = (float) $spec->length_cm > 0 ? (float) $spec->bag_weight_g / ((float) $spec->length_cm / 100) : 0;

            foreach (array_values($data['rolls'] ?? []) as $index => $roll) {
                $gpm = (float) $roll['meters'] > 0 ? round((float) $roll['net_kg'] * 1000 / (float) $roll['meters'], 2) : 0;
                $outputKg += (float) $roll['net_kg'];
                $outputMeters += (float) $roll['meters'];
                DB::table('erp_fabric_rolls')->insert([
                    'roll_no' => $roll['roll_no'] ?? sprintf('%s/R%02d', $entry->entry_no, $index + 1), 'production_entry_id' => $id, 'loom_id' => $roll['loom_id'] ?? $entry->machine_id, 'item_id' => $itemId,
                    'meters' => $roll['meters'], 'gross_kg' => $roll['gross_kg'] ?? null, 'net_kg' => $roll['net_kg'], 'width_cm' => $roll['width_cm'] ?? null, 'ppi' => $roll['ppi'] ?? null,
                    'gsm_actual' => $gpm, 'gsm_alert' => $expectedGpm > 0 && abs($gpm - $expectedGpm) / $expectedGpm > 0.10, 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        if ($flow['output'] === 'stitched') {
            $outputPcs = (float) ($data['output_pcs'] ?? 0);
            $outputKg = (float) ($data['output_kg'] ?? 0);

            if ($outputPcs <= 0 || $outputKg <= 0) {
                throw ValidationException::withMessages(['output_pcs' => 'Stitching output requires the bag count and its total weight in kg.']);
            }
        }

        if ($flow['output'] === 'bales') {
            foreach (array_values($data['bales'] ?? []) as $index => $bale) {
                $outputKg += (float) $bale['net_kg'];
                $outputPcs += (float) $bale['bag_count'];
                DB::table('erp_bales')->insert([
                    'bale_no' => $bale['bale_no'] ?? sprintf('%s/BL%02d', $entry->entry_no, $index + 1), 'production_entry_id' => $id, 'bag_spec_id' => $order->bag_spec_id,
                    'sales_order_line_id' => $bale['sales_order_line_id'] ?? $order->sales_order_line_id, 'item_id' => $this->stock->bagItemId($order->bag_spec_id),
                    'bag_count' => $bale['bag_count'], 'gross_kg' => $bale['gross_kg'] ?? null, 'net_kg' => $bale['net_kg'], 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        if (in_array($flow['output'], ['bobbins', 'rolls', 'bales'], true) && $outputKg <= 0) {
            throw ValidationException::withMessages([$flow['output'] => ucfirst($flow['output']).' produced must be recorded.']);
        }

        if ($stage === 'packing' && abs($outputPcs - (float) DB::table('erp_production_inputs')->where('production_entry_id', $id)->sum('qty_pcs')) > 0.0005) {
            throw ValidationException::withMessages(['bales' => 'Bagged quantity in bales must equal the stitched bags consumed.']);
        }

        $wastage = 0.0;

        foreach ($data['wastages'] ?? [] as $waste) {
            $wastage += (float) $waste['qty_kg'];
            DB::table('erp_wastage_entries')->insert(['production_entry_id' => $id, 'reason_code_id' => $waste['reason_code_id'], 'qty_kg' => $waste['qty_kg'], 'created_at' => $now, 'updated_at' => $now]);
        }

        if ($stage === 'extrusion' && ! empty($data['batch'])) {
            DB::table('erp_extrusion_batches')->insert([
                'production_entry_id' => $id, 'recipe_id' => $data['batch']['recipe_id'] ?? $order->recipe_id, 'actual_mix' => json_encode($data['batch']['actual_mix'] ?? null), 'temp_zones' => json_encode($data['batch']['temp_zones'] ?? null),
                'stretch_ratio' => $data['batch']['stretch_ratio'] ?? null, 'line_speed' => $data['batch']['line_speed'] ?? null, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $variance = round($inputKg - $outputKg - $wastage, 3);
        DB::table('erp_production_entries')->where('id', $id)->update([
            'input_kg' => round($inputKg, 3), 'output_kg' => round($outputKg, 3), 'output_pcs' => $outputPcs, 'output_meters' => $outputMeters, 'wastage_kg' => round($wastage, 3),
            'balance_variance_kg' => $variance, 'balance_flag' => $inputKg > 0 && abs($variance) > $inputKg * self::BALANCE_TOLERANCE,
        ]);
    }

    private function clearChildren(int $id): void
    {
        foreach (['erp_production_inputs', 'erp_wastage_entries', 'erp_extrusion_batches', 'erp_bobbins', 'erp_fabric_rolls', 'erp_bales'] as $table) {
            DB::table($table)->where('production_entry_id', $id)->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: int|null, 1: float, 2: float} item id, kg, pieces
     */
    private function resolveInput(array $input): array
    {
        $type = $input['type'];
        $id = (int) $input['id'];

        if ($type === 'lot') {
            $lot = DB::table('erp_lots')->where('id', $id)->first() ?? throw ValidationException::withMessages(['inputs' => "Lot {$id} does not exist."]);
            $kg = round((float) ($input['qty_kg'] ?? 0), 3);

            if ($kg <= 0) {
                throw ValidationException::withMessages(['inputs' => "Enter the kg of lot {$lot->lot_no} issued to the line."]);
            }

            return [(int) $lot->item_id, $kg, 0.0];
        }

        if ($type === 'stitched') {
            $source = DB::table('erp_production_entries')->join('erp_work_orders', 'erp_work_orders.id', '=', 'erp_production_entries.work_order_id')
                ->where('erp_production_entries.id', $id)->where('erp_work_orders.stage', 'stitching')->where('erp_production_entries.status', 'verified')->first(['erp_production_entries.*', 'erp_work_orders.bag_spec_id']);

            if ($source === null) {
                throw ValidationException::withMessages(['inputs' => "Entry {$id} is not a verified stitching entry."]);
            }

            $pcs = round((float) ($input['qty_pcs'] ?? 0), 3);
            $used = (float) DB::table('erp_production_inputs')->join('erp_production_entries', 'erp_production_entries.id', '=', 'erp_production_inputs.production_entry_id')
                ->where('input_type', 'stitched')->where('input_id', $id)->whereIn('erp_production_entries.status', ['draft', 'submitted', 'verified'])->sum('qty_pcs');

            if ($pcs <= 0 || $pcs + $used > (float) $source->output_pcs + 0.0005) {
                throw ValidationException::withMessages(['inputs' => 'Only '.max(0, (float) $source->output_pcs - $used)." bags remain unpacked from entry {$source->entry_no}."]);
            }

            return [$this->stock->bagItemId($source->bag_spec_id), round((float) $source->output_kg * $pcs / (float) $source->output_pcs, 3), $pcs];
        }

        $table = $type === 'bobbin' ? 'erp_bobbins' : 'erp_fabric_rolls';
        $unit = DB::table($table)->where('id', $id)->first() ?? throw ValidationException::withMessages(['inputs' => ucfirst($type)." {$id} does not exist."]);

        if ($unit->status !== 'in_stock' || $unit->qc_status !== 'pass') {
            throw ValidationException::withMessages(['inputs' => ucfirst($type)." {$unit->{$type.'_no'}} is not available (status {$unit->status}, QC {$unit->qc_status})."]);
        }

        return [(int) $unit->item_id, (float) $unit->net_kg, $type === 'roll' ? (float) $unit->meters : 1.0];
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function consume(string $stage, object $input, object $entry, array $base): void
    {
        $store = fn (string $type): int => $this->stock->storeIdOfType($type);

        if ($input->input_type === 'lot') {
            $lot = DB::table('erp_lots')->where('id', $input->input_id)->first();

            if ($lot->qc_status !== 'pass') {
                throw ValidationException::withMessages(['inputs' => "Lot {$lot->lot_no} is on QC {$lot->qc_status} and cannot be issued."]);
            }

            $this->stock->post($base + ['item_id' => $input->item_id, 'lot_id' => $lot->id, 'store_id' => $store('raw_material'), 'kg_out' => $input->qty_kg, 'remarks' => "Issued to {$entry->entry_no}"]);

            return;
        }

        if ($input->input_type === 'stitched') {
            $this->stock->post($base + ['item_id' => $input->item_id, 'store_id' => $store('stitched_wip'), 'kg_out' => $input->qty_kg, 'pcs_out' => $input->qty_pcs, 'remarks' => "Packed in {$entry->entry_no}"]);

            return;
        }

        $table = $input->input_type === 'bobbin' ? 'erp_bobbins' : 'erp_fabric_rolls';
        DB::table($table)->where('id', $input->input_id)->update(['status' => 'consumed', 'consumed_in_entry_id' => $entry->id, 'updated_at' => now()]);
        $this->stock->post($base + [
            'item_id' => $input->item_id, 'store_id' => $store($input->input_type === 'bobbin' ? 'tape_wip' : 'fabric_wip'), 'kg_out' => $input->qty_kg, 'pcs_out' => $input->qty_pcs, 'remarks' => "Consumed in {$entry->entry_no}",
        ]);
    }

    /**
     * Posts outputs to stock and returns them as [type, id, kg] for the traceability links.
     *
     * @param  array<string, mixed>  $base
     * @return list<array{0: string, 1: int, 2: float}>
     */
    private function produce(string $stage, object $order, object $spec, object $entry, array $base): array
    {
        $id = (int) $entry->id;
        $outputs = [];

        if ($stage === 'extrusion') {
            foreach (DB::table('erp_bobbins')->where('production_entry_id', $id)->get() as $bobbin) {
                $this->stock->post($base + ['item_id' => $bobbin->item_id, 'store_id' => $this->stock->storeIdOfType('tape_wip'), 'kg_in' => $bobbin->net_kg, 'pcs_in' => 1, 'remarks' => "Bobbin {$bobbin->bobbin_no}"]);
                DB::table('erp_bobbins')->where('id', $bobbin->id)->update(['status' => 'in_stock', 'updated_at' => now()]);
                $this->stock->barcode('bobbin', $bobbin->id, 'BOB-'.$bobbin->id);
                $outputs[] = ['bobbin', (int) $bobbin->id, (float) $bobbin->net_kg];
            }
        } elseif ($stage === 'weaving') {
            foreach (DB::table('erp_fabric_rolls')->where('production_entry_id', $id)->get() as $roll) {
                $this->stock->post($base + ['item_id' => $roll->item_id, 'store_id' => $this->stock->storeIdOfType('fabric_wip'), 'kg_in' => $roll->net_kg, 'pcs_in' => $roll->meters, 'remarks' => "Roll {$roll->roll_no}"]);
                DB::table('erp_fabric_rolls')->where('id', $roll->id)->update(['status' => 'in_stock', 'updated_at' => now()]);
                $this->stock->barcode('roll', $roll->id, 'ROL-'.$roll->id);
                $outputs[] = ['roll', (int) $roll->id, (float) $roll->net_kg];
            }
        } elseif ($stage === 'stitching') {
            $this->stock->post($base + ['item_id' => $order->output_item_id ?? $this->stock->bagItemId($spec->id), 'store_id' => $this->stock->storeIdOfType('stitched_wip'), 'kg_in' => $entry->output_kg, 'pcs_in' => $entry->output_pcs, 'remarks' => "Stitched in {$entry->entry_no}"]);
            $outputs[] = ['stitched', $id, (float) $entry->output_kg];
        } else {
            foreach (DB::table('erp_bales')->where('production_entry_id', $id)->get() as $bale) {
                $this->stock->post($base + ['item_id' => $bale->item_id, 'store_id' => $this->stock->storeIdOfType('finished_goods'), 'kg_in' => $bale->net_kg, 'pcs_in' => $bale->bag_count, 'remarks' => "Bale {$bale->bale_no}"]);
                DB::table('erp_bales')->where('id', $bale->id)->update(['status' => 'in_stock', 'updated_at' => now()]);
                $this->stock->barcode('bale', $bale->id, 'BAL-'.$bale->id);
                $outputs[] = ['bale', (int) $bale->id, (float) $bale->net_kg];
            }
        }

        return $outputs;
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function postWastage(int $entryId, array $base): void
    {
        foreach (DB::table('erp_wastage_entries')->where('production_entry_id', $entryId)->get() as $waste) {
            $scrapItem = DB::table('erp_reason_codes')->where('id', $waste->reason_code_id)->value('scrap_item_id');

            if ($scrapItem === null) {
                continue;
            }

            $this->stock->post($base + ['item_id' => $scrapItem, 'store_id' => $this->stock->storeIdOfType('scrap'), 'kg_in' => $waste->qty_kg, 'rate' => 0, 'remarks' => 'Production wastage']);
            DB::table('erp_wastage_entries')->where('id', $waste->id)->update(['sent_to_scrap_store' => true]);
        }
    }

    /**
     * Writes the bale -> roll -> bobbin -> lot graph; each output is linked to every input in proportion to its share of the output weight.
     *
     * @param  Collection<int, object>  $inputs
     * @param  list<array{0: string, 1: int, 2: float}>  $outputs
     */
    private function linkConsumption(int $entryId, $inputs, array $outputs): void
    {
        $totalOutput = array_sum(array_column($outputs, 2));

        foreach ($outputs as [$type, $outputId, $kg]) {
            $share = $totalOutput > 0 ? $kg / $totalOutput : 1 / max(1, count($outputs));

            foreach ($inputs as $input) {
                DB::table('erp_consumption_links')->insert([
                    'output_type' => $type, 'output_id' => $outputId, 'input_type' => $input->input_type, 'input_id' => $input->input_id,
                    'qty_kg' => round((float) $input->qty_kg * $share, 3), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function assertOutputsUnused(int $entryId): void
    {
        $used = DB::table('erp_bobbins')->where('production_entry_id', $entryId)->where('status', 'consumed')->exists()
            || DB::table('erp_fabric_rolls')->where('production_entry_id', $entryId)->where('status', 'consumed')->exists()
            || DB::table('erp_bales')->where('production_entry_id', $entryId)->whereIn('status', ['loaded', 'dispatched'])->exists()
            || DB::table('erp_production_inputs')->join('erp_production_entries', 'erp_production_entries.id', '=', 'erp_production_inputs.production_entry_id')
                ->where('input_type', 'stitched')->where('input_id', $entryId)->whereIn('erp_production_entries.status', ['draft', 'submitted', 'verified'])->exists();

        if ($used) {
            throw ValidationException::withMessages(['status' => 'The output of this entry is already used downstream; cancel the dependent entries or dispatch first.']);
        }
    }

    private function producedQty(string $uom, object $entry): float
    {
        return match ($uom) {
            'meter' => (float) $entry->output_meters,
            'piece' => (float) $entry->output_pcs,
            default => (float) $entry->output_kg,
        };
    }

    private function assertEntryAllowed(object $order): void
    {
        if (! in_array($order->status, ['released', 'in_progress'], true)) {
            throw ValidationException::withMessages(['work_order_id' => "Work order {$order->wo_no} is '{$order->status}'; release it before recording production."]);
        }
    }

    private function workOrder(int $id): object
    {
        return DB::table('erp_work_orders')->where('id', $id)->first() ?? throw ValidationException::withMessages(['work_order_id' => 'Work order not found.']);
    }

    private function entry(int $id): object
    {
        return DB::table('erp_production_entries')->where('id', $id)->first() ?? throw new NotFoundHttpException('Production entry not found.');
    }
}
