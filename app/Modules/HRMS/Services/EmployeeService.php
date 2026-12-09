<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Files\DocumentService;
use App\Models\Role;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeDocument;
use App\Modules\HRMS\Models\EmploymentHistory;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\HrmsAccessScope;
use App\Modules\HRMS\Support\Masker;
use App\Modules\HRMS\Support\NumberSequence;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmployeeService
{
    private const SECTIONS = ['addresses', 'bank', 'emergency_contacts', 'education', 'experiences'];

    private const NON_COLUMNS = ['addresses', 'bank', 'emergency_contacts', 'education', 'experiences', 'effective_date', 'change_reason'];

    private const TRACKED = ['company_id', 'branch_id', 'department_id', 'designation_id', 'grade_id', 'reporting_manager_id', 'employment_type', 'status'];

    public function __construct(
        private AuditLogger $auditLogger,
        private HrmsAccessScope $scope,
        private EmployeeAccess $access,
        private NumberSequence $sequence,
        private DocumentService $documents,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     * @return Builder<Employee>
     */
    public function filteredQuery(User $user, array $params): Builder
    {
        $query = $this->access->constrain(Employee::query(), $user)
            ->with(['company:id,name,code', 'branch:id,name,code', 'department:id,name,code', 'designation:id,name', 'reportingManager:id,employee_code,first_name,middle_name,last_name']);

        if (filled($params['search'] ?? null)) {
            $term = '%'.addcslashes(trim((string) $params['search']), '%_\\').'%';
            $query->where(fn (Builder $nested) => $nested
                ->where('employee_code', 'like', $term)
                ->orWhere('first_name', 'like', $term)
                ->orWhere('last_name', 'like', $term)
                ->orWhere('email', 'like', $term)
                ->orWhere('mobile', 'like', $term)
                ->orWhereRaw("concat_ws(' ', first_name, middle_name, last_name) like ?", [$term]));
        }

        foreach (['company_id', 'branch_id', 'department_id', 'designation_id', 'status', 'employment_type', 'reporting_manager_id'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        return $query->orderBy('first_name')->orderBy('id');
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        return $this->filteredQuery($user, $params)->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    public function show(Employee $employee): Employee
    {
        return $employee->load([
            'company:id,name,code', 'branch:id,name,code', 'department:id,name,code', 'designation:id,name', 'grade:id,name,code',
            'reportingManager:id,employee_code,first_name,middle_name,last_name', 'secondaryManager:id,employee_code,first_name,middle_name,last_name',
            'addresses', 'bankDetail', 'emergencyContacts', 'education', 'experiences', 'user:id,email,is_active',
        ])->loadCount('directReports');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Employee
    {
        $this->assertScope($actor, $data['company_id'], $data['branch_id']);

        return DB::transaction(function () use ($data, $actor): Employee {
            $this->assertNotDuplicate($data);
            $columns = $this->columns($data);
            $columns['employee_code'] = $this->sequence->next('employee', 'EMP-', 5);
            $employee = Employee::query()->create($columns);
            $this->syncSections($employee, $data);
            $this->recordHistory($employee, 'joined', $employee->joining_date->toDateString(), [], $employee->only(self::TRACKED), 'Joined the company');
            $this->auditLogger->record($actor, 'hrms.employee.created', $employee, [], $this->auditable($employee), ['sections' => array_values(array_intersect(self::SECTIONS, array_keys($data)))]);

            return $this->show($employee);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Employee $employee, array $data, User $actor): Employee
    {
        $this->assertScope($actor, $data['company_id'] ?? $employee->company_id, $data['branch_id'] ?? $employee->branch_id);

        return DB::transaction(function () use ($employee, $data, $actor): Employee {
            $this->assertNotDuplicate($data, $employee);
            $this->assertNoReportingCycle($employee, $data['reporting_manager_id'] ?? $employee->reporting_manager_id, $data['secondary_manager_id'] ?? $employee->secondary_manager_id);
            $before = $employee->only(self::TRACKED);
            $old = $this->auditable($employee);
            $employee->update($this->columns($data, $employee));
            $this->syncSections($employee, $data);
            $changed = array_filter($employee->only(self::TRACKED), fn ($value, $key) => (string) $value !== (string) $before[$key], ARRAY_FILTER_USE_BOTH);

            if ($changed !== []) {
                $this->recordHistory($employee, $this->changeType(array_keys($changed)), $data['effective_date'] ?? now()->toDateString(), array_intersect_key($before, $changed), $changed, $data['change_reason'] ?? null);
            }

            $this->syncLogin($employee);
            $this->auditLogger->record($actor, 'hrms.employee.updated', $employee, $old, $this->auditable($employee), ['sections' => array_values(array_intersect(self::SECTIONS, array_keys($data)))]);

            return $this->show($employee->refresh());
        });
    }

    public function delete(Employee $employee, User $actor): void
    {
        DB::transaction(function () use ($employee, $actor): void {
            if ($employee->directReports()->exists()) {
                throw ValidationException::withMessages(['employee' => 'Reassign this employee\'s direct reports before deleting the record.']);
            }

            $old = $this->auditable($employee);
            $employee->delete();
            $this->auditLogger->record($actor, 'hrms.employee.deleted', $employee, $old);
        });
    }

    /**
     * @param  list<int>  $ids
     */
    public function bulkStatus(array $ids, string $status, User $actor): int
    {
        $employees = Employee::query()->whereIn('id', $ids)->get()->filter(fn (Employee $employee): bool => $this->access->inHrScope($actor, $employee));

        DB::transaction(function () use ($employees, $status, $actor): void {
            foreach ($employees as $employee) {
                $previous = $employee->status;

                if ($previous === $status) {
                    continue;
                }

                $employee->update(['status' => $status]);
                $this->recordHistory($employee, 'status_change', now()->toDateString(), ['status' => $previous], ['status' => $status], 'Bulk status change');
                $this->syncLogin($employee);
                $this->auditLogger->record($actor, 'hrms.employee.status-changed', $employee, ['status' => $previous], ['status' => $status]);
            }
        });

        return $employees->count();
    }

    public function storePhoto(Employee $employee, UploadedFile $file, User $actor): Employee
    {
        $path = $file->store('hrms/employee-photos', 'local');
        $previous = $employee->photo_path;
        $employee->forceFill(['photo_path' => $path])->save();
        $this->auditLogger->record($actor, 'hrms.employee.photo-updated', $employee);

        if ($previous !== null) {
            Storage::disk('local')->delete($previous);
        }

        return $employee->refresh();
    }

    /**
     * @param  array{category: string, title?: string|null, expiry_date?: string|null}  $data
     */
    public function storeDocument(Employee $employee, UploadedFile $file, array $data, User $actor): EmployeeDocument
    {
        app(EmployeeDocumentService::class)->assertCategory($employee, $data['category'], $data['expiry_date'] ?? null);

        return DB::transaction(function () use ($employee, $file, $data, $actor): EmployeeDocument {
            $document = $this->documents->store($file, $actor);
            $record = EmployeeDocument::query()->create([
                'employee_id' => $employee->getKey(),
                'document_id' => $document->getKey(),
                'category' => $data['category'],
                'title' => $data['title'] ?? null,
                'expiry_date' => $data['expiry_date'] ?? null,
                'status' => 'pending', 'is_current' => true,
            ]);
            $this->auditLogger->record($actor, 'hrms.employee-document.uploaded', $employee, [], ['category' => $record->category, 'document_id' => $document->getKey()]);

            return $record->load('document');
        });
    }

    public function deleteDocument(EmployeeDocument $record, User $actor): void
    {
        $record->delete();
        $this->auditLogger->record($actor, 'hrms.employee-document.deleted', $record->employee, ['category' => $record->category]);
    }

    /**
     * Creates an ERP login for the employee (never exposing a password) and emails a password-setup link.
     *
     * @return array{user_id: int, reset_link_sent: bool}
     */
    public function createLogin(Employee $employee, User $actor): array
    {
        if ($employee->user_id !== null) {
            throw ValidationException::withMessages(['employee' => 'This employee already has a login.']);
        }

        if (blank($employee->email)) {
            throw ValidationException::withMessages(['email' => 'Add a work email to the employee before creating a login.']);
        }

        if (User::query()->where('email', Str::lower($employee->email))->exists()) {
            throw ValidationException::withMessages(['email' => 'A user with this email address already exists.']);
        }

        $user = DB::transaction(function () use ($employee, $actor): User {
            $user = User::query()->create([
                'name' => $employee->full_name,
                'email' => Str::lower($employee->email),
                'employee_id' => $employee->employee_code,
                'password' => Str::random(40),
                'is_active' => $employee->status === 'active',
            ]);

            if ($role = Role::query()->where('slug', 'employee')->where('is_active', true)->first()) {
                $user->roles()->attach($role, ['assigned_by' => $actor->getKey()]);
            }

            $employee->forceFill(['user_id' => $user->getKey()])->save();
            $this->auditLogger->record($actor, 'hrms.employee.login-created', $employee, [], ['user_id' => $user->getKey()]);

            return $user;
        });

        $sent = false;

        try {
            $sent = Password::sendResetLink(['email' => $user->email]) === Password::RESET_LINK_SENT;
        } catch (\Throwable $exception) {
            report($exception);
        }

        return ['user_id' => $user->getKey(), 'reset_link_sent' => $sent];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function hierarchy(User $user): array
    {
        return $this->access->constrain(Employee::query(), $user)
            ->with(['designation:id,name', 'department:id,name'])
            ->orderBy('first_name')->limit(2000)->get()
            ->map(fn (Employee $employee): array => [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'name' => $employee->full_name,
                'designation' => $employee->designation?->name,
                'department' => $employee->department?->name,
                'status' => $employee->status,
                'manager_id' => $employee->reporting_manager_id,
            ])->all();
    }

    private function assertScope(User $actor, int $companyId, int $branchId): void
    {
        if (! $this->scope->allows($actor, $companyId, $branchId)) {
            throw new AuthorizationException('You do not have access to this company or branch.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertNotDuplicate(array $data, ?Employee $employee = null): void
    {
        foreach (['pan_number' => 'pan_hash', 'aadhaar_number' => 'aadhaar_hash'] as $field => $hashColumn) {
            $hash = Masker::fingerprint($data[$field] ?? null);

            if ($hash !== null && Employee::withTrashed()->where($hashColumn, $hash)->when($employee, fn (Builder $query) => $query->whereKeyNot($employee->getKey()))->exists()) {
                throw ValidationException::withMessages([$field => 'Another employee record already uses this identity number.']);
            }
        }

        if ($employee === null || isset($data['first_name']) || isset($data['last_name']) || isset($data['date_of_birth'])) {
            $duplicate = Employee::query()
                ->where('company_id', $data['company_id'] ?? $employee?->company_id)
                ->where('first_name', $data['first_name'] ?? $employee?->first_name)
                ->where('last_name', $data['last_name'] ?? $employee?->last_name)
                ->whereDate('date_of_birth', $data['date_of_birth'] ?? $employee?->date_of_birth)
                ->when($employee, fn (Builder $query) => $query->whereKeyNot($employee->getKey()))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['first_name' => 'An employee with the same name and date of birth already exists in this company.']);
            }
        }
    }

    private function assertNoReportingCycle(Employee $employee, ?int $managerId, ?int $secondaryId): void
    {
        foreach ([$managerId, $secondaryId] as $start) {
            $cursor = $start;

            for ($depth = 0; $cursor !== null && $depth < 50; $depth++) {
                if ($cursor === $employee->getKey()) {
                    throw ValidationException::withMessages(['reporting_manager_id' => 'This reporting line would create a loop in the hierarchy.']);
                }

                $cursor = Employee::query()->whereKey($cursor)->value('reporting_manager_id');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function columns(array $data, ?Employee $employee = null): array
    {
        $columns = array_diff_key($data, array_flip(self::NON_COLUMNS));

        foreach (['pan_number' => 'pan_hash', 'aadhaar_number' => 'aadhaar_hash'] as $field => $hashColumn) {
            if (array_key_exists($field, $columns)) {
                $columns[$field] = filled($columns[$field]) ? $columns[$field] : null;
                $columns[$hashColumn] = Masker::fingerprint($columns[$field]);
            }
        }

        if ($employee === null) {
            $columns['status'] ??= 'active';
            $columns['probation_months'] ??= 0;
        }

        return $columns;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncSections(Employee $employee, array $data): void
    {
        if (array_key_exists('addresses', $data)) {
            foreach (['current', 'permanent'] as $type) {
                $address = $data['addresses'][$type] ?? null;

                if ($address === null || ! array_filter($address)) {
                    $employee->addresses()->where('type', $type)->delete();

                    continue;
                }

                $employee->addresses()->updateOrCreate(['type' => $type], $address);
            }
        }

        if (array_key_exists('bank', $data)) {
            $data['bank'] === null ? $employee->bankDetail()->delete() : $employee->bankDetail()->updateOrCreate([], $data['bank']);
        }

        foreach (['emergency_contacts' => 'emergencyContacts', 'education' => 'education', 'experiences' => 'experiences'] as $key => $relation) {
            if (array_key_exists($key, $data)) {
                $employee->{$relation}()->delete();
                $employee->{$relation}()->createMany($data[$key]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function recordHistory(Employee $employee, string $type, string $date, array $old, array $new, ?string $reason = null): void
    {
        EmploymentHistory::query()->create([
            'employee_id' => $employee->getKey(),
            'change_type' => $type,
            'effective_date' => $date,
            'old_values' => $old,
            'new_values' => $new,
            'reason' => $reason,
            'created_by' => request()->user()?->getKey(),
        ]);
    }

    /**
     * @param  list<string>  $keys
     */
    private function changeType(array $keys): string
    {
        return match (true) {
            (bool) array_intersect($keys, ['company_id', 'branch_id', 'department_id']) => 'transfer',
            (bool) array_intersect($keys, ['designation_id', 'grade_id']) => 'promotion',
            in_array('status', $keys, true) => 'status_change',
            default => 'update',
        };
    }

    /** Keeps the linked ERP user aligned with the employee record and locks out separated employees. */
    private function syncLogin(Employee $employee): void
    {
        if ($employee->user === null) {
            return;
        }

        $employee->user->forceFill(['name' => $employee->full_name, 'employee_id' => $employee->employee_code])->save();

        if (in_array($employee->status, ['inactive', 'separated'], true) && $employee->user->is_active) {
            $employee->user->forceFill(['is_active' => false, 'deactivated_at' => now()])->save();
            $employee->user->tokens()->delete();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function auditable(Employee $employee): array
    {
        return Arr::except($employee->only($employee->getFillable()), Employee::SENSITIVE);
    }
}
