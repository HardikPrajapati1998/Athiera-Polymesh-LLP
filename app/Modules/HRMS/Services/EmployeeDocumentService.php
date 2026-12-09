<?php

namespace App\Modules\HRMS\Services;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Core\Files\DocumentService;
use App\Models\User;
use App\Modules\HRMS\Enums\EmployeeDocumentCategory;
use App\Modules\HRMS\Models\DocumentCategory;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeDocument;
use App\Modules\HRMS\Support\EmployeeAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Employee document register: categories, verification, renewal history and expiry reminders.
 */
class EmployeeDocumentService
{
    public const RELATIONS = ['document', 'employee:id,user_id,employee_code,first_name,middle_name,last_name,company_id,reporting_manager_id'];

    public function __construct(
        private AuditLogger $auditLogger,
        private EmployeeAccess $access,
        private PermissionService $permissions,
        private DocumentService $files,
    ) {}

    /**
     * A category is valid when it is built in or an active custom category of the employee's company.
     */
    public function assertCategory(Employee $employee, string $category, ?string $expiry): void
    {
        $custom = DocumentCategory::query()->where('company_id', $employee->company_id)->where('code', strtoupper($category))->where('is_active', true)->first();

        if ($custom === null && ! in_array($category, EmployeeDocumentCategory::values(), true)) {
            throw ValidationException::withMessages(['category' => 'Choose a valid document category.']);
        }

        if ($custom?->requires_expiry && blank($expiry)) {
            throw ValidationException::withMessages(['expiry_date' => 'This document category requires an expiry date.']);
        }
    }

    /**
     * Cross-employee register. Defaults to current versions; "expiring_within" and "expired" narrow it for renewals.
     *
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = EmployeeDocument::query()->with(self::RELATIONS)
            ->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        if (! filter_var($params['include_history'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('is_current', true);
        }

        if (filter_var($params['mine'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('employee_id', $this->access->currentEmployee($user)?->getKey() ?? 0);
        }

        foreach (['employee_id', 'category', 'status'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        if (filled($params['expiring_within'] ?? null)) {
            $query->whereNotNull('expiry_date')->whereDate('expiry_date', '>=', today())->whereDate('expiry_date', '<=', today()->addDays((int) $params['expiring_within']));
        }

        if (filter_var($params['expired'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereNotNull('expiry_date')->whereDate('expiry_date', '<', today());
        }

        return $query->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderByDesc('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    public function verify(User $actor, EmployeeDocument $record, ?string $note): EmployeeDocument
    {
        return $this->decide($actor, $record, 'verified', $note);
    }

    public function reject(User $actor, EmployeeDocument $record, string $note): EmployeeDocument
    {
        return $this->decide($actor, $record, 'rejected', $note);
    }

    private function decide(User $actor, EmployeeDocument $record, string $status, ?string $note): EmployeeDocument
    {
        return DB::transaction(function () use ($actor, $record, $status, $note): EmployeeDocument {
            $locked = EmployeeDocument::query()->lockForUpdate()->with('employee')->findOrFail($record->getKey());

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'This document was already reviewed.']);
            }

            if ($this->access->isSelf($actor, $locked->employee) && ! $this->permissions->isSuperAdministrator($actor)) {
                throw new AuthorizationException('You cannot verify your own documents.');
            }

            $locked->update(['status' => $status, 'verified_at' => $status === 'verified' ? now() : null, 'verified_by' => $actor->getKey(), 'verification_note' => $note]);
            $this->auditLogger->record($actor, "hrms.employee-document.{$status}", $locked->employee, ['status' => 'pending'], ['status' => $status, 'category' => $locked->category]);

            return $locked->load(self::RELATIONS);
        });
    }

    /**
     * Replaces a document with a newer file; the old version stays in the history as superseded.
     *
     * @param  array{expiry_date?: string|null, title?: string|null}  $data
     */
    public function renew(User $actor, EmployeeDocument $record, UploadedFile $file, array $data): EmployeeDocument
    {
        return DB::transaction(function () use ($actor, $record, $file, $data): EmployeeDocument {
            $locked = EmployeeDocument::query()->lockForUpdate()->with('employee')->findOrFail($record->getKey());

            if (! $locked->is_current) {
                throw ValidationException::withMessages(['document' => 'Only the current version of a document can be renewed.']);
            }

            $this->assertCategory($locked->employee, $locked->category, $data['expiry_date'] ?? null);

            if (isset($data['expiry_date']) && $locked->expiry_date !== null && Carbon::parse($data['expiry_date'])->lte($locked->expiry_date)) {
                throw ValidationException::withMessages(['expiry_date' => 'The renewed document must expire after the current one ('.$locked->expiry_date->toDateString().').']);
            }

            $stored = $this->files->store($file, $actor);
            $renewed = EmployeeDocument::query()->create([
                'employee_id' => $locked->employee_id, 'document_id' => $stored->getKey(), 'category' => $locked->category,
                'title' => $data['title'] ?? $locked->title, 'expiry_date' => $data['expiry_date'] ?? null, 'renewal_of_id' => $locked->getKey(), 'status' => 'pending', 'is_current' => true,
            ]);
            $locked->update(['is_current' => false]);
            $this->auditLogger->record($actor, 'hrms.employee-document.renewed', $locked->employee, ['document_id' => $locked->document_id], ['document_id' => $stored->getKey(), 'category' => $locked->category]);

            return $renewed->load(self::RELATIONS);
        });
    }

    /**
     * Every version of a document, oldest first.
     *
     * @return list<EmployeeDocument>
     */
    public function history(EmployeeDocument $record): array
    {
        $root = $record;

        for ($depth = 0; $depth < 50 && $root->renewal_of_id !== null; $depth++) {
            $parent = EmployeeDocument::withTrashed()->find($root->renewal_of_id);

            if ($parent === null) {
                break;
            }

            $root = $parent;
        }

        $chain = [$root->load(self::RELATIONS)];

        for ($depth = 0; $depth < 50; $depth++) {
            $next = EmployeeDocument::withTrashed()->with(self::RELATIONS)->where('renewal_of_id', end($chain)->getKey())->first();

            if ($next === null) {
                break;
            }

            $chain[] = $next;
        }

        return $chain;
    }

    /**
     * Notifies the employee and their reporting manager about current documents that expire within the window.
     * A document is reminded once per expiry date, so the command is safe to run daily.
     */
    public function sendReminders(int $days = 30): int
    {
        $sent = 0;

        EmployeeDocument::query()->with(['employee.reportingManager', 'employee.user', 'document'])->where('is_current', true)->whereNull('reminder_sent_at')
            ->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', today()->addDays($days))
            ->whereHas('employee', fn (Builder $employee) => $employee->where('status', '!=', 'separated'))
            ->each(function (EmployeeDocument $record) use (&$sent): void {
                $recipients = collect([$record->employee->user, $record->employee->reportingManager?->user])->filter()->unique('id');
                app(HrmsNotifier::class)->send($recipients, 'document.expiring', [
                    'document' => $record->title ?: $record->category, 'employee' => $record->employee->full_name,
                    'state' => $record->expiry_date->isPast() ? 'expired' : 'expires', 'expiry' => $record->expiry_date->toDateString(),
                ], ['employee_id' => $record->employee_id, 'document_id' => $record->getKey()]);
                $record->forceFill(['reminder_sent_at' => now()])->save();
                $sent++;
            });

        return $sent;
    }
}
