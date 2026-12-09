<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Candidate;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Onboarding;
use App\Modules\HRMS\Models\OnboardingTask;
use App\Modules\HRMS\Support\EmployeeAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OnboardingService
{
    /** @var array<string, array{0: string, 1: string, 2: bool}> key => [title, description, required] */
    public const CHECKLIST = [
        'document_verification' => ['Document verification', 'Verify identity, address, education and experience documents.', true],
        'personal_details_verification' => ['Personal details verification', 'Confirm personal and contact details with the employee.', true],
        'bank_details_verification' => ['Bank details verification', 'Verify bank account and IFSC for salary credit.', true],
        'department_assignment' => ['Department assignment', 'Employee is assigned to a department.', true],
        'designation_assignment' => ['Designation assignment', 'Employee is assigned a designation.', true],
        'reporting_manager_assignment' => ['Reporting manager assignment', 'A reporting manager is assigned.', true],
        'policy_acknowledgement' => ['Policy acknowledgement', 'Employee has acknowledged company policies.', true],
        'it_asset_assignment' => ['IT asset assignment', 'Laptop, access card and accounts are issued.', false],
    ];

    public function __construct(private AuditLogger $auditLogger, private EmployeeAccess $access) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = Onboarding::query()
            ->with(['employee:id,employee_code,first_name,last_name,department_id,designation_id,joining_date', 'employee.department:id,name', 'employee.designation:id,name'])
            ->withCount(['tasks', 'tasks as done_count' => fn (Builder $tasks) => $tasks->whereIn('status', ['done', 'waived'])])
            ->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        if (filled($params['status'] ?? null)) {
            $query->where('status', $params['status']);
        }

        if (filled($params['search'] ?? null)) {
            $term = '%'.addcslashes(trim((string) $params['search']), '%_\\').'%';
            $query->whereHas('employee', fn (Builder $employee) => $employee->where(fn (Builder $nested) => $nested->where('first_name', 'like', $term)->orWhere('last_name', 'like', $term)->orWhere('employee_code', 'like', $term)));
        }

        return $query->latest('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    public function show(Onboarding $onboarding): Onboarding
    {
        return $onboarding->load(['employee:id,employee_code,first_name,last_name,department_id,designation_id,reporting_manager_id,joining_date', 'employee.department:id,name', 'employee.designation:id,name', 'tasks'])
            ->loadCount(['tasks', 'tasks as done_count' => fn (Builder $tasks) => $tasks->whereIn('status', ['done', 'waived'])]);
    }

    /**
     * Creates the checklist once per employee; assignment tasks the employee record already satisfies start as done.
     */
    public function start(Employee $employee, ?Candidate $candidate, User $actor): Onboarding
    {
        $onboarding = Onboarding::query()->firstOrCreate(
            ['employee_id' => $employee->getKey()],
            ['candidate_id' => $candidate?->getKey(), 'status' => 'pending', 'started_at' => now()],
        );

        if (! $onboarding->wasRecentlyCreated) {
            return $this->show($onboarding);
        }

        $auto = [
            'department_assignment' => $employee->department_id !== null,
            'designation_assignment' => $employee->designation_id !== null,
            'reporting_manager_assignment' => $employee->reporting_manager_id !== null,
        ];
        $order = 0;

        foreach (self::CHECKLIST as $key => [$title, $description, $required]) {
            $done = $auto[$key] ?? false;
            OnboardingTask::query()->create([
                'onboarding_id' => $onboarding->getKey(), 'task_key' => $key, 'title' => $title, 'description' => $description, 'is_required' => $required,
                'status' => $done ? 'done' : 'pending', 'completed_by' => $done ? $actor->getKey() : null, 'completed_at' => $done ? now() : null, 'sort_order' => ++$order,
            ]);
        }

        $this->refreshStatus($onboarding, $actor);
        $this->auditLogger->record($actor, 'hrms.onboarding.started', $onboarding, [], ['employee_id' => $employee->getKey()]);
        $notifier = app(HrmsNotifier::class);
        $notifier->send($notifier->employee($employee), 'onboarding.started', ['employee' => $employee->full_name], ['onboarding_id' => $onboarding->getKey()], $actor);
        $notifier->send(Employee::query()->with('user')->whereKey($employee->reporting_manager_id)->get()->pluck('user'), 'onboarding.team', ['employee' => $employee->full_name], ['onboarding_id' => $onboarding->getKey()], $actor);

        return $this->show($onboarding);
    }

    /**
     * @param  array{status: string, notes?: string|null}  $data
     */
    public function updateTask(OnboardingTask $task, array $data, User $actor): Onboarding
    {
        return DB::transaction(function () use ($task, $data, $actor): Onboarding {
            $onboarding = Onboarding::query()->lockForUpdate()->findOrFail($task->onboarding_id);

            if ($data['status'] === 'waived' && blank($data['notes'] ?? null)) {
                throw ValidationException::withMessages(['notes' => 'A note is required to waive a task.']);
            }

            $old = $task->only(['status', 'notes']);
            $done = $data['status'] !== 'pending';
            $task->update([
                'status' => $data['status'],
                'notes' => $data['notes'] ?? $task->notes,
                'completed_by' => $done ? $actor->getKey() : null,
                'completed_at' => $done ? now() : null,
            ]);
            $this->refreshStatus($onboarding, $actor);
            $this->auditLogger->record($actor, 'hrms.onboarding.task-updated', $onboarding, $old + ['task' => $task->task_key], ['status' => $task->status, 'notes' => $task->notes, 'task' => $task->task_key]);

            return $this->show($onboarding);
        });
    }

    private function refreshStatus(Onboarding $onboarding, User $actor): void
    {
        $tasks = $onboarding->tasks()->get();
        $pendingRequired = $tasks->where('is_required', true)->where('status', 'pending')->count();
        $anyDone = $tasks->whereIn('status', ['done', 'waived'])->isNotEmpty();
        $status = $pendingRequired === 0 ? 'completed' : ($anyDone ? 'in_progress' : 'pending');

        $onboarding->update([
            'status' => $status,
            'completed_at' => $status === 'completed' ? ($onboarding->completed_at ?? now()) : null,
            'completed_by' => $status === 'completed' ? ($onboarding->completed_by ?? $actor->getKey()) : null,
        ]);
    }
}
