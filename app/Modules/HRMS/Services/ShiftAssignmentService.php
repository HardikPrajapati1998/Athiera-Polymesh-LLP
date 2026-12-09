<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeShift;
use App\Modules\HRMS\Models\Shift;
use App\Modules\HRMS\Support\EmployeeAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shift assignments are dated records, so history is kept and a temporary shift reverts by itself when it ends.
 */
class ShiftAssignmentService
{
    public function __construct(private AuditLogger $auditLogger, private EmployeeAccess $access) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = EmployeeShift::query()
            ->with(['employee:id,employee_code,first_name,middle_name,last_name,department_id', 'employee.department:id,name', 'shift:id,name,code,start_time,end_time'])
            ->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        foreach (['employee_id', 'shift_id', 'source'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        if (filled($params['department_id'] ?? null)) {
            $query->whereHas('employee', fn (Builder $employee) => $employee->where('department_id', $params['department_id']));
        }

        if (filter_var($params['current'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $today = now()->toDateString();
            $query->whereDate('effective_from', '<=', $today)->where(fn (Builder $nested) => $nested->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today));
        }

        return $query->orderByDesc('effective_from')->orderByDesc('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    public function assign(User $actor, Employee $employee, Shift $shift, string $from, ?string $to, string $source = 'assignment'): EmployeeShift
    {
        if (! $this->access->inHrScope($actor, $employee)) {
            throw new AuthorizationException('You cannot assign shifts to this employee.');
        }

        return DB::transaction(function () use ($actor, $employee, $shift, $from, $to, $source): EmployeeShift {
            $assignment = $this->create($employee, $shift, $from, $to, $source);
            $this->auditLogger->record($actor, 'hrms.shift.assigned', $employee, [], ['shift' => $shift->code, 'from' => $from, 'to' => $to]);

            return $assignment->load(['employee:id,employee_code,first_name,middle_name,last_name', 'shift:id,name,code,start_time,end_time']);
        });
    }

    /**
     * Assigns one shift to a department or a list of employees in one go; returns how many were assigned.
     *
     * @param  list<int>|null  $employeeIds
     */
    public function assignMany(User $actor, Shift $shift, ?int $departmentId, ?array $employeeIds, string $from, ?string $to): int
    {
        if (blank($departmentId) && blank($employeeIds)) {
            throw ValidationException::withMessages(['department_id' => 'Choose a department or at least one employee.']);
        }

        return DB::transaction(function () use ($actor, $shift, $departmentId, $employeeIds, $from, $to): int {
            $employees = Employee::query()->where('company_id', $shift->company_id)->where('status', 'active')
                ->when($departmentId, fn (Builder $query) => $query->where('department_id', $departmentId))
                ->when($employeeIds, fn (Builder $query) => $query->whereIn('id', $employeeIds))->get()
                ->filter(fn (Employee $employee): bool => $this->access->inHrScope($actor, $employee));
            $count = 0;

            foreach ($employees as $employee) {
                if ($this->create($employee, $shift, $from, $to, 'assignment', false) !== null) {
                    $count++;
                }
            }

            $this->auditLogger->record($actor, 'hrms.shift.bulk-assigned', $shift, [], ['department_id' => $departmentId, 'employees' => $count, 'from' => $from, 'to' => $to]);

            return $count;
        });
    }

    public function delete(EmployeeShift $assignment, User $actor): void
    {
        if ($assignment->effective_from->lte(now()->startOfDay())) {
            throw ValidationException::withMessages(['assignment' => 'An assignment that has started cannot be deleted; assign a new shift instead.']);
        }

        $assignment->delete();
        $this->auditLogger->record($actor, 'hrms.shift.assignment-deleted', $assignment->employee, ['shift_id' => $assignment->shift_id, 'from' => $assignment->effective_from->toDateString()]);
    }

    /**
     * Creates an assignment; with $strict false a duplicate returns null instead of failing.
     */
    public function create(Employee $employee, Shift $shift, string $from, ?string $to, string $source, bool $strict = true): ?EmployeeShift
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = $to ? Carbon::parse($to)->startOfDay() : null;

        if ($employee->status !== 'active') {
            throw ValidationException::withMessages(['employee_id' => 'Shifts can only be assigned to active employees.']);
        }

        if ($shift->company_id !== $employee->company_id || ! $shift->is_active) {
            throw ValidationException::withMessages(['shift_id' => 'The shift must be active and belong to the employee\'s company.']);
        }

        if ($start->lt(now()->startOfDay()) || ($end !== null && $end->lt($start))) {
            throw ValidationException::withMessages(['effective_from' => 'The assignment must start today or later and end on or after its start.']);
        }

        $duplicate = EmployeeShift::query()->where('employee_id', $employee->getKey())->where('shift_id', $shift->getKey())->whereDate('effective_from', $start->toDateString())
            ->where(fn (Builder $query) => $end === null ? $query->whereNull('effective_to') : $query->whereDate('effective_to', $end->toDateString()))->exists();

        if ($duplicate) {
            if ($strict) {
                throw ValidationException::withMessages(['effective_from' => 'This shift is already assigned for the same period.']);
            }

            return null;
        }

        return EmployeeShift::query()->create(['employee_id' => $employee->getKey(), 'shift_id' => $shift->getKey(), 'effective_from' => $start->toDateString(), 'effective_to' => $end?->toDateString(), 'source' => $source]);
    }
}
