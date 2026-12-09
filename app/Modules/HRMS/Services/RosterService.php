<?php

namespace App\Modules\HRMS\Services;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Attendance;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Roster;
use App\Modules\HRMS\Models\Shift;
use App\Modules\HRMS\Support\EmployeeAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rosters are per-day overrides (a different shift or a day off) that only take effect once approved.
 */
class RosterService
{
    public const MAX_DAYS = 62;

    public const HORIZON_DAYS = 90;

    public function __construct(private AuditLogger $auditLogger, private EmployeeAccess $access, private PermissionService $permissions) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = Roster::query()
            ->with(['employee:id,employee_code,first_name,middle_name,last_name,department_id', 'employee.department:id,name', 'shift:id,name,code,start_time,end_time'])
            ->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        foreach (['employee_id', 'status', 'shift_id'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        if (filled($params['department_id'] ?? null)) {
            $query->whereHas('employee', fn (Builder $employee) => $employee->where('department_id', $params['department_id']));
        }

        if (filled($params['from'] ?? null)) {
            $query->whereDate('roster_date', '>=', $params['from']);
        }

        if (filled($params['to'] ?? null)) {
            $query->whereDate('roster_date', '<=', $params['to']);
        }

        return $query->orderByDesc('roster_date')->orderBy('employee_id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    /**
     * Creates or replaces roster entries for employees over a date range.
     *
     * @param  array<string, mixed>  $data
     * @return array{created: int, updated: int, skipped: int}
     */
    public function bulk(User $actor, array $data): array
    {
        $from = Carbon::parse($data['from_date'])->startOfDay();
        $to = Carbon::parse($data['to_date'])->startOfDay();
        $isOff = (bool) ($data['is_off'] ?? false);
        $shift = filled($data['shift_id'] ?? null) ? Shift::query()->where('is_active', true)->find($data['shift_id']) : null;

        if ($isOff === ($shift !== null) || ($isOff === false && $shift === null)) {
            throw ValidationException::withMessages(['shift_id' => 'Choose either a shift or mark the days as off.']);
        }

        if ($from->lt(now()->startOfDay()) || $to->lt($from) || $from->diffInDays($to) >= self::MAX_DAYS || $to->gt(now()->addDays(self::HORIZON_DAYS))) {
            throw ValidationException::withMessages(['from_date' => 'Roster dates must be from today, within '.self::HORIZON_DAYS.' days ahead, and cover at most '.self::MAX_DAYS.' days.']);
        }

        $employees = Employee::query()->where('status', 'active')
            ->when(filled($data['employee_ids'] ?? null), fn (Builder $query) => $query->whereIn('id', $data['employee_ids']))
            ->when(filled($data['department_id'] ?? null), fn (Builder $query) => $query->where('department_id', $data['department_id']))
            ->get()->filter(fn (Employee $employee): bool => $this->access->canSee($actor, $employee));

        if ($employees->isEmpty()) {
            throw ValidationException::withMessages(['employee_ids' => 'No eligible employees were selected.']);
        }

        return DB::transaction(function () use ($actor, $employees, $from, $to, $isOff, $shift, $data): array {
            $result = ['created' => 0, 'updated' => 0, 'skipped' => 0];

            foreach ($employees as $employee) {
                if ($shift !== null && $shift->company_id !== $employee->company_id) {
                    throw ValidationException::withMessages(['shift_id' => "The shift does not belong to {$employee->full_name}'s company."]);
                }

                $status = $this->canApprove($actor, $employee) ? 'approved' : 'pending';

                for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
                    if (Attendance::query()->where('employee_id', $employee->getKey())->whereDate('attendance_date', $day->toDateString())->exists()) {
                        $result['skipped']++;

                        continue;
                    }

                    $roster = Roster::query()->where('employee_id', $employee->getKey())->whereDate('roster_date', $day->toDateString())->first();
                    $values = ['shift_id' => $shift?->getKey(), 'is_off' => $isOff, 'status' => $status, 'note' => $data['note'] ?? null, 'approved_by' => $status === 'approved' ? $actor->getKey() : null, 'approved_at' => $status === 'approved' ? now() : null];

                    if ($roster === null) {
                        Roster::query()->create(['employee_id' => $employee->getKey(), 'roster_date' => $day->toDateString(), ...$values]);
                        $result['created']++;
                    } else {
                        $roster->update($values);
                        $result['updated']++;
                    }
                }
            }

            $this->auditLogger->record($actor, 'hrms.roster.saved', $employees->first(), [], [...$result, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'employees' => $employees->count()]);

            return $result;
        });
    }

    public function decide(Roster $roster, string $action, User $actor, ?string $note = null): Roster
    {
        return DB::transaction(function () use ($roster, $action, $actor, $note): Roster {
            $locked = Roster::query()->lockForUpdate()->findOrFail($roster->getKey());

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'Only pending roster entries can be approved or rejected.']);
            }

            if (! $this->canApprove($actor, $locked->employee)) {
                throw ValidationException::withMessages(['status' => 'You cannot approve your own roster.']);
            }

            if ($action === 'reject' && blank($note)) {
                throw ValidationException::withMessages(['note' => 'A reason is required to reject a roster entry.']);
            }

            $locked->update(['status' => $action === 'approve' ? 'approved' : 'rejected', 'approved_by' => $actor->getKey(), 'approved_at' => now(), 'note' => $note ?? $locked->note]);
            $this->auditLogger->record($actor, "hrms.roster.{$action}", $locked->employee, [], ['date' => $locked->roster_date->toDateString()], ['note' => $note]);

            return $locked->load(['employee:id,employee_code,first_name,middle_name,last_name', 'shift:id,name,code,start_time,end_time']);
        });
    }

    public function delete(Roster $roster, User $actor): void
    {
        if ($roster->roster_date->lt(now()->startOfDay())) {
            throw ValidationException::withMessages(['roster' => 'Past roster entries cannot be deleted.']);
        }

        $roster->delete();
        $this->auditLogger->record($actor, 'hrms.roster.deleted', $roster->employee, ['date' => $roster->roster_date->toDateString()]);
    }

    public function canApprove(User $actor, Employee $employee): bool
    {
        return $actor->hasPermissionTo('hrms.rosters.approve') && ($this->permissions->isSuperAdministrator($actor) || ! $this->access->isSelf($actor, $employee));
    }
}
