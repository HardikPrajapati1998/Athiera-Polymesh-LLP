<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Feedback;
use App\Modules\HRMS\Models\ImprovementPlan;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\PerformanceAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Feedback to colleagues and improvement plans (performance coaching records).
 */
class FeedbackService
{
    public function __construct(private AuditLogger $auditLogger, private EmployeeAccess $access, private PerformanceAccess $performance) {}

    /**
     * A user sees feedback about people they can see, plus any feedback they wrote.
     *
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = Feedback::query()->with(['employee:id,employee_code,first_name,middle_name,last_name', 'giver:id,name'])
            ->where(fn (Builder $visible) => $visible->where('given_by', $user->getKey())->orWhereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user)));

        if (filled($params['employee_id'] ?? null)) {
            $query->where('employee_id', $params['employee_id']);
        }

        if (filter_var($params['mine'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('employee_id', $this->access->currentEmployee($user)?->getKey() ?? 0);
        }

        return $query->latest('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    /**
     * @param  array{employee_id: int, type: string, message: string, cycle_id?: int|null}  $data
     */
    public function give(User $actor, array $data): Feedback
    {
        $me = $this->access->currentEmployee($actor);
        $employee = Employee::query()->where('status', 'active')->findOrFail($data['employee_id']);

        if ($me === null || $me->getKey() === $employee->getKey()) {
            throw ValidationException::withMessages(['employee_id' => 'Feedback goes to a colleague, not to yourself.']);
        }

        if ($me->company_id !== $employee->company_id) {
            throw ValidationException::withMessages(['employee_id' => 'Choose an employee of your company.']);
        }

        $feedback = Feedback::query()->create([...$data, 'given_by' => $actor->getKey()]);
        $this->auditLogger->record($actor, 'hrms.feedback.given', $employee, [], ['type' => $data['type']]);

        return $feedback->load(['employee:id,employee_code,first_name,middle_name,last_name', 'giver:id,name']);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function plans(User $user, array $params): LengthAwarePaginator
    {
        $query = ImprovementPlan::query()->with('employee:id,employee_code,first_name,middle_name,last_name')->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        foreach (['employee_id', 'status'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        return $query->latest('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createPlan(User $actor, array $data): ImprovementPlan
    {
        $employee = Employee::query()->where('status', 'active')->findOrFail($data['employee_id']);

        if (! $this->performance->manages($actor, $employee)) {
            throw ValidationException::withMessages(['employee_id' => 'You can only create plans for the people you manage.']);
        }

        if (ImprovementPlan::query()->where('employee_id', $employee->getKey())->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['employee_id' => 'This employee already has an active improvement plan.']);
        }

        $plan = ImprovementPlan::query()->create([...$data, 'status' => 'active']);
        $this->auditLogger->record($actor, 'hrms.improvement-plan.created', $employee, [], ['title' => $plan->title, 'end_date' => $plan->end_date->toDateString()]);

        return $plan->load('employee:id,employee_code,first_name,middle_name,last_name');
    }

    /**
     * Closes a plan as completed or cancelled, or extends its end date; each needs a written outcome.
     */
    public function closePlan(ImprovementPlan $plan, User $actor, string $outcome, string $note, ?string $newEnd = null): ImprovementPlan
    {
        if ($plan->status !== 'active') {
            throw ValidationException::withMessages(['status' => 'Only an active plan can be updated.']);
        }

        if (! $this->performance->manages($actor, $plan->employee)) {
            throw ValidationException::withMessages(['status' => 'You cannot update this plan.']);
        }

        if ($outcome === 'extended' && ($newEnd === null || Carbon::parse($newEnd)->lte($plan->end_date))) {
            throw ValidationException::withMessages(['end_date' => 'An extension needs a later end date.']);
        }

        $plan->update($outcome === 'extended' ? ['end_date' => $newEnd, 'outcome' => $note] : ['status' => $outcome, 'outcome' => $note]);
        $this->auditLogger->record($actor, "hrms.improvement-plan.{$outcome}", $plan->employee, [], ['title' => $plan->title], ['note' => $note]);

        return $plan->load('employee:id,employee_code,first_name,middle_name,last_name');
    }
}
