<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Goal;
use App\Modules\HRMS\Models\Kpi;
use App\Modules\HRMS\Models\ReviewCycle;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\PerformanceAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Goals are proposed by employees and become active once their manager approves; managers can also set goals directly.
 */
class GoalService
{
    private const RELATIONS = ['employee:id,employee_code,first_name,middle_name,last_name,company_id', 'kpi:id,name,code', 'cycle:id,name'];

    public function __construct(private AuditLogger $auditLogger, private EmployeeAccess $access, private PerformanceAccess $performance) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = Goal::query()->with(self::RELATIONS)->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        foreach (['employee_id', 'status', 'cycle_id'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        if (filter_var($params['mine'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('employee_id', $this->access->currentEmployee($user)?->getKey() ?? 0);
        }

        return $query->orderBy('due_date')->orderBy('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): Goal
    {
        $me = $this->access->currentEmployee($actor);
        $employee = filled($data['employee_id'] ?? null) ? Employee::query()->findOrFail($data['employee_id']) : $me;

        if ($employee === null || $employee->status !== 'active') {
            throw ValidationException::withMessages(['employee_id' => 'Choose an active employee.']);
        }

        $own = $me !== null && $me->getKey() === $employee->getKey();

        if (! $own && ! $this->performance->manages($actor, $employee)) {
            throw ValidationException::withMessages(['employee_id' => 'You can only set goals for yourself or the people you manage.']);
        }

        $this->validateLinks($employee, $data);

        return DB::transaction(function () use ($actor, $employee, $own, $data): Goal {
            $goal = Goal::query()->create([...$data, 'employee_id' => $employee->getKey(), 'status' => $own ? 'proposed' : 'active', 'approved_by' => $own ? null : $actor->getKey(), 'progress' => 0]);
            $this->auditLogger->record($actor, 'hrms.goal.created', $employee, [], ['title' => $goal->title, 'status' => $goal->status]);

            return $goal->load(self::RELATIONS);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Goal $goal, User $actor, array $data): Goal
    {
        $owner = $this->access->isSelf($actor, $goal->employee);

        if (! in_array($goal->status, ['proposed', 'active'], true) || ($owner && $goal->status !== 'proposed') || (! $owner && ! $this->performance->manages($actor, $goal->employee))) {
            throw ValidationException::withMessages(['status' => 'This goal can no longer be edited by you.']);
        }

        $this->validateLinks($goal->employee, [...$goal->only(['kpi_id', 'cycle_id', 'due_date']), ...$data]);
        $old = $goal->only(['title', 'weight', 'due_date']);
        $goal->update($data);
        $this->auditLogger->record($actor, 'hrms.goal.updated', $goal->employee, $old, $goal->only(['title', 'weight', 'due_date']));

        return $goal->load(self::RELATIONS);
    }

    public function updateProgress(Goal $goal, User $actor, int $progress): Goal
    {
        return DB::transaction(function () use ($goal, $actor, $progress): Goal {
            $locked = Goal::query()->lockForUpdate()->findOrFail($goal->getKey());

            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['status' => 'Progress can only be updated on an active goal.']);
            }

            if (! $this->access->isSelf($actor, $locked->employee) && ! $this->performance->manages($actor, $locked->employee)) {
                throw ValidationException::withMessages(['status' => 'You cannot update this goal.']);
            }

            $locked->update(['progress' => $progress, 'status' => $progress >= 100 ? 'achieved' : 'active']);
            $this->auditLogger->record($actor, 'hrms.goal.progress', $locked->employee, [], ['title' => $locked->title, 'progress' => $progress]);

            return $locked->load(self::RELATIONS);
        });
    }

    public function decide(Goal $goal, string $action, User $actor, ?string $note = null): Goal
    {
        return DB::transaction(function () use ($goal, $action, $actor, $note): Goal {
            $locked = Goal::query()->lockForUpdate()->findOrFail($goal->getKey());

            if ($locked->status !== 'proposed') {
                throw ValidationException::withMessages(['status' => 'Only a proposed goal can be approved or rejected.']);
            }

            if (! $this->performance->manages($actor, $locked->employee)) {
                throw ValidationException::withMessages(['status' => 'You cannot decide goals for this employee.']);
            }

            if ($action === 'reject' && blank($note)) {
                throw ValidationException::withMessages(['note' => 'Say why the goal is rejected.']);
            }

            $locked->update(['status' => $action === 'approve' ? 'active' : 'cancelled', 'approved_by' => $actor->getKey()]);
            $this->auditLogger->record($actor, "hrms.goal.{$action}", $locked->employee, [], ['title' => $locked->title], ['note' => $note]);

            return $locked->load(self::RELATIONS);
        });
    }

    public function delete(Goal $goal, User $actor): void
    {
        $owner = $this->access->isSelf($actor, $goal->employee);

        if ($goal->status !== 'proposed' || (! $owner && ! $this->performance->manages($actor, $goal->employee))) {
            throw ValidationException::withMessages(['status' => 'Only a proposed goal can be deleted.']);
        }

        $goal->delete();
        $this->auditLogger->record($actor, 'hrms.goal.deleted', $goal->employee, ['title' => $goal->title]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateLinks(Employee $employee, array $data): void
    {
        if (filled($data['kpi_id'] ?? null) && ! Kpi::query()->where('company_id', $employee->company_id)->where('is_active', true)->whereKey($data['kpi_id'])->exists()) {
            throw ValidationException::withMessages(['kpi_id' => 'Choose an active KPI of the employee\'s company.']);
        }

        if (filled($data['cycle_id'] ?? null) && ! ReviewCycle::query()->where('company_id', $employee->company_id)->whereIn('status', ['draft', 'active'])->whereKey($data['cycle_id'])->exists()) {
            throw ValidationException::withMessages(['cycle_id' => 'Choose a draft or active review cycle of the employee\'s company.']);
        }

        if (isset($data['due_date']) && Carbon::parse($data['due_date'])->lt(now()->startOfDay())) {
            throw ValidationException::withMessages(['due_date' => 'The due date cannot be in the past.']);
        }
    }
}
