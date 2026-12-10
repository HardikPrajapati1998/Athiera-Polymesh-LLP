<?php

namespace App\Modules\HRMS\Services;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Core\Files\DocumentService;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Holiday;
use App\Modules\HRMS\Models\LeaveApplication;
use App\Modules\HRMS\Models\LeaveApproval;
use App\Modules\HRMS\Models\LeaveAttachment;
use App\Modules\HRMS\Models\LeavePolicy;
use App\Modules\HRMS\Models\LeaveType;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\HrmsAccessScope;
use App\Modules\HRMS\Support\ShiftResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveApplicationService
{
    /** Furthest back a leave may start. */
    public const BACKDATE_DAYS = 30;

    public function __construct(
        private AuditLogger $auditLogger,
        private EmployeeAccess $access,
        private HrmsAccessScope $scope,
        private PermissionService $permissions,
        private ShiftResolver $resolver,
        private LeaveBalanceService $balances,
        private DocumentService $documents,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = LeaveApplication::query()
            ->with(['employee:id,employee_code,first_name,middle_name,last_name,department_id', 'leaveType:id,name,code,is_paid', 'attachments.document:id,original_name,size_bytes'])
            ->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        foreach (['status', 'employee_id', 'leave_type_id'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        if (filled($params['from'] ?? null)) {
            $query->whereDate('to_date', '>=', $params['from']);
        }

        if (filled($params['to'] ?? null)) {
            $query->whereDate('from_date', '<=', $params['to']);
        }

        if (filter_var($params['mine'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('employee_id', $this->access->currentEmployee($user)?->getKey() ?? 0);
        }

        if (filter_var($params['awaiting_me'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $ids = (clone $query)->where('status', 'pending')->get()->filter(fn (LeaveApplication $application): bool => $this->canActAtCurrentLevel($user, $application))->pluck('id');
            $query->whereIn('id', $ids);
        }

        return $query->orderByDesc('from_date')->orderByDesc('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    public function show(LeaveApplication $application): LeaveApplication
    {
        return $application->load(['employee:id,employee_code,first_name,middle_name,last_name,department_id', 'leaveType:id,name,code,is_paid', 'approvals.approver:id,name', 'attachments.document:id,original_name,size_bytes']);
    }

    public function addAttachment(LeaveApplication $application, UploadedFile $file, User $actor): LeaveApplication
    {
        return DB::transaction(function () use ($application, $file, $actor): LeaveApplication {
            $locked = LeaveApplication::query()->lockForUpdate()->findOrFail($application->getKey());

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['file' => 'Documents can only be added while the application is pending.']);
            }

            $limit = app(SettingsService::class)->int('leave.max_attachments');

            if ($locked->attachments()->count() >= $limit) {
                throw ValidationException::withMessages(['file' => "An application can have at most {$limit} documents."]);
            }

            $document = $this->documents->store($file, $actor);
            LeaveAttachment::query()->create(['application_id' => $locked->getKey(), 'document_id' => $document->getKey()]);
            $this->auditLogger->record($actor, 'hrms.leave.attachment-added', $locked->employee, [], ['application_id' => $locked->getKey(), 'document_id' => $document->getKey()]);

            return $this->show($locked);
        });
    }

    public function removeAttachment(LeaveApplication $application, LeaveAttachment $attachment, User $actor): LeaveApplication
    {
        abort_unless($attachment->application_id === $application->getKey(), 404);

        if ($application->status !== 'pending') {
            throw ValidationException::withMessages(['file' => 'Documents can only be removed while the application is pending.']);
        }

        $document = $attachment->document;
        $attachment->delete();
        $this->documents->delete($document, $actor);

        return $this->show($application);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function apply(User $actor, array $data): LeaveApplication
    {
        $self = $this->access->currentEmployee($actor);
        $employee = filled($data['employee_id'] ?? null) ? Employee::query()->findOrFail($data['employee_id']) : $self;

        if ($employee === null) {
            throw ValidationException::withMessages(['employee_id' => 'Your account is not linked to an employee record.']);
        }

        if ($self?->getKey() !== $employee->getKey() && ! ($actor->hasPermissionTo('hrms.leave-applications.update') && $this->access->canSee($actor, $employee))) {
            throw new AuthorizationException('You cannot apply leave for this employee.');
        }

        $type = LeaveType::query()->where('company_id', $employee->company_id)->where('is_active', true)->find($data['leave_type_id']);

        if ($type === null) {
            throw ValidationException::withMessages(['leave_type_id' => 'This leave type is not available for the employee.']);
        }

        return DB::transaction(function () use ($actor, $employee, $type, $data): LeaveApplication {
            Employee::query()->whereKey($employee->getKey())->lockForUpdate()->first();
            $from = Carbon::parse($data['from_date'])->startOfDay();
            $to = Carbon::parse($data['to_date'] ?? $data['from_date'])->startOfDay();
            $session = $data['half_day_session'] ?? null;
            $days = $this->validate($employee, $type, $from, $to, $session);

            $application = LeaveApplication::query()->create([
                'employee_id' => $employee->getKey(), 'leave_type_id' => $type->getKey(), 'from_date' => $from->toDateString(), 'to_date' => $to->toDateString(),
                'half_day_session' => $session, 'days' => $days, 'reason' => $data['reason'], 'status' => 'pending', 'levels' => $this->levelsFor($employee, $type), 'current_level' => 0,
            ]);
            $this->auditLogger->record($actor, 'hrms.leave.applied', $employee, [], ['application_id' => $application->getKey(), 'days' => $days, 'from' => $from->toDateString(), 'to' => $to->toDateString()]);

            app(HrmsNotifier::class)->send(app(HrmsNotifier::class)->approvers($employee, 'hrms.leave-applications.approve'), 'leave.applied', ['employee' => $employee->full_name, 'leave_type' => $type->name, 'days' => $days, 'from' => $from->toDateString(), 'to' => $to->toDateString()], ['application_id' => $application->getKey()], $actor);

            return $this->show($application);
        });
    }

    public function decide(LeaveApplication $application, string $action, User $actor, ?string $note = null): LeaveApplication
    {
        return DB::transaction(function () use ($application, $action, $actor, $note): LeaveApplication {
            $locked = LeaveApplication::query()->lockForUpdate()->findOrFail($application->getKey());

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'This leave application has already been decided.']);
            }

            $role = $locked->levels[$locked->current_level];

            if (! $this->canActAt($actor, $locked, $role)) {
                throw ValidationException::withMessages(['status' => "This application is waiting for {$role} approval, which you cannot give."]);
            }

            if ($action === 'reject' && blank($note)) {
                throw ValidationException::withMessages(['note' => 'A reason is required to reject leave.']);
            }

            LeaveApproval::query()->create(['application_id' => $locked->getKey(), 'level' => $locked->current_level, 'level_role' => $role, 'approver_id' => $actor->getKey(), 'action' => $action === 'approve' ? 'approved' : 'rejected', 'note' => $note]);

            if ($action === 'reject') {
                $locked->update(['status' => 'rejected']);
            } elseif ($locked->current_level + 1 < count($locked->levels)) {
                $locked->update(['current_level' => $locked->current_level + 1]);
            } else {
                $this->finalise($locked, $actor);
            }

            $this->auditLogger->record($actor, "hrms.leave.{$action}", $locked->employee, [], ['application_id' => $locked->getKey(), 'level' => $role, 'status' => $locked->status], ['note' => $note]);

            if ($locked->status !== 'pending') {
                app(HrmsNotifier::class)->send(app(HrmsNotifier::class)->employee($locked->employee), 'leave.decided', ['leave_type' => $locked->leaveType->name, 'from' => $locked->from_date->toDateString(), 'to' => $locked->to_date->toDateString(), 'status' => $locked->status], ['application_id' => $locked->getKey()], $actor);
            }

            return $this->show($locked);
        });
    }

    public function cancel(LeaveApplication $application, User $actor, ?string $note = null): LeaveApplication
    {
        return DB::transaction(function () use ($application, $actor, $note): LeaveApplication {
            $locked = LeaveApplication::query()->lockForUpdate()->findOrFail($application->getKey());

            if (! in_array($locked->status, ['pending', 'approved'], true)) {
                throw ValidationException::withMessages(['status' => 'Only pending or approved leave can be cancelled.']);
            }

            if ($this->access->isSelf($actor, $locked->employee) && $locked->status === 'approved' && $locked->from_date->isPast() && ! $locked->from_date->isToday()) {
                throw ValidationException::withMessages(['status' => 'Leave that has already started can only be cancelled by HR.']);
            }

            if ($locked->status === 'approved') {
                $this->balances->credit($locked->employee, $locked->leaveType, $locked->from_date->year, 'reversal', (float) $locked->days, null, "Cancelled leave #{$locked->getKey()}", $actor, $locked->getKey());
            }

            $before = $locked->status;
            $locked->update(['status' => 'cancelled']);
            $this->auditLogger->record($actor, 'hrms.leave.cancelled', $locked->employee, ['status' => $before], ['status' => 'cancelled'], ['note' => $note]);

            return $this->show($locked);
        });
    }

    /**
     * @return array{applications: list<array<string, mixed>>, holidays: list<array<string, mixed>>}
     */
    public function calendar(User $user, string $month): array
    {
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $applications = LeaveApplication::query()->with(['employee:id,employee_code,first_name,middle_name,last_name,company_id', 'leaveType:id,name,code'])->whereIn('status', ['pending', 'approved'])
            ->whereDate('from_date', '<=', $end->toDateString())->whereDate('to_date', '>=', $start->toDateString())
            ->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user))->orderBy('from_date')->get();
        $companyIds = $applications->pluck('employee.company_id')->push($this->access->currentEmployee($user)?->company_id)->filter()->unique()->values();
        $holidays = Holiday::query()->where('is_active', true)->whereDate('holiday_date', '>=', $start->toDateString())->whereDate('holiday_date', '<=', $end->toDateString())
            ->where(fn (Builder $query) => $query->whereIn('company_id', $companyIds)->orWhere(fn (Builder $scoped) => $this->scope->constrain($scoped, $user, 'company_id', 'branch_id')))->orderBy('holiday_date')->get();

        return [
            'applications' => $applications->map(fn (LeaveApplication $application): array => [
                'id' => $application->id, 'employee' => ['id' => $application->employee->id, 'employee_code' => $application->employee->employee_code, 'full_name' => $application->employee->full_name],
                'leave_type' => $application->leaveType->only(['id', 'name', 'code']), 'from_date' => $application->from_date->toDateString(), 'to_date' => $application->to_date->toDateString(),
                'days' => (float) $application->days, 'status' => $application->status,
            ])->all(),
            'holidays' => $holidays->map(fn (Holiday $holiday): array => ['id' => $holiday->id, 'name' => $holiday->name, 'holiday_date' => $holiday->holiday_date->toDateString(), 'type' => $holiday->type])->all(),
        ];
    }

    public function canActAtCurrentLevel(User $actor, LeaveApplication $application): bool
    {
        return $application->status === 'pending' && $this->canActAt($actor, $application, $application->levels[$application->current_level] ?? 'hr');
    }

    private function canActAt(User $actor, LeaveApplication $application, string $role): bool
    {
        if ($this->permissions->isSuperAdministrator($actor)) {
            return true;
        }

        $employee = $application->employee;

        if ($this->access->isSelf($actor, $employee) || ! $actor->hasPermissionTo('hrms.leave-applications.approve') || $application->approvals()->where('approver_id', $actor->getKey())->exists()) {
            return false;
        }

        $me = $this->access->currentEmployee($actor);

        return $role === 'manager'
            ? $me !== null && in_array($employee->getKey(), $this->access->teamIds($me), true)
            : $this->access->inHrScope($actor, $employee);
    }

    private function finalise(LeaveApplication $application, User $actor): void
    {
        $type = $application->leaveType;
        $year = $application->from_date->year;

        if ($type->is_paid) {
            $available = $this->balances->balanceOf($application->employee, $type, $year);

            if ($available < (float) $application->days) {
                throw ValidationException::withMessages(['days' => "Insufficient {$type->name} balance ({$available} available)."]);
            }
        }

        if ($this->balances->credit($application->employee, $type, $year, 'deduction', -(float) $application->days, null, "Leave #{$application->getKey()}", $actor, $application->getKey()) === null) {
            throw ValidationException::withMessages(['status' => 'This leave has already been deducted.']);
        }

        $application->update(['status' => 'approved']);
    }

    /**
     * Validates dates, notice, overlaps and balance, and returns the chargeable days.
     */
    private function validate(Employee $employee, LeaveType $type, Carbon $from, Carbon $to, ?string $session): float
    {
        $today = now()->startOfDay();

        if ($employee->status !== 'active') {
            throw ValidationException::withMessages(['employee_id' => 'Leave can only be applied for active employees.']);
        }

        if ($to->lt($from)) {
            throw ValidationException::withMessages(['to_date' => 'The end date cannot be before the start date.']);
        }

        if ($from->year !== $to->year) {
            throw ValidationException::withMessages(['to_date' => 'A leave application cannot span two calendar years. Apply separately for each year.']);
        }

        if ($from->lt($today->copy()->subDays(self::BACKDATE_DAYS))) {
            throw ValidationException::withMessages(['from_date' => 'Leave cannot start more than '.self::BACKDATE_DAYS.' days in the past.']);
        }

        if ($from->lt($employee->joining_date->startOfDay())) {
            throw ValidationException::withMessages(['from_date' => 'Leave cannot start before the joining date.']);
        }

        if ($type->gender_restriction !== null && $employee->gender !== $type->gender_restriction) {
            throw ValidationException::withMessages(['leave_type_id' => "{$type->name} is not applicable to this employee."]);
        }

        if ($session !== null && (! $type->allow_half_day || ! $from->isSameDay($to))) {
            throw ValidationException::withMessages(['half_day_session' => 'A half day is only possible for a single day of a leave type that allows it.']);
        }

        if ($type->min_notice_days > 0 && $today->diffInDays($from, false) < $type->min_notice_days) {
            throw ValidationException::withMessages(['from_date' => "{$type->name} needs at least {$type->min_notice_days} days' notice."]);
        }

        $days = $this->chargeableDays($employee, $type, $from, $to);

        if ($days > 0 && $session !== null) {
            $days = 0.5;
        }

        if ($days <= 0) {
            throw ValidationException::withMessages(['from_date' => 'The selected dates are all holidays or weekly offs.']);
        }

        if ($type->max_consecutive_days !== null && $days > $type->max_consecutive_days) {
            throw ValidationException::withMessages(['to_date' => "{$type->name} allows at most {$type->max_consecutive_days} consecutive days."]);
        }

        $this->assertNoOverlap($employee, $from, $to, $session);

        if ($type->is_paid) {
            $available = $this->balances->balanceOf($employee, $type, $from->year) - $this->balances->pendingDays($employee, $type, $from->year);

            if ($days > $available) {
                throw ValidationException::withMessages(['leave_type_id' => "Insufficient {$type->name} balance: {$days} days requested, {$available} available."]);
            }
        }

        return $days;
    }

    private function assertNoOverlap(Employee $employee, Carbon $from, Carbon $to, ?string $session): void
    {
        $overlapping = LeaveApplication::query()->where('employee_id', $employee->getKey())->whereIn('status', ['pending', 'approved'])
            ->whereDate('from_date', '<=', $to->toDateString())->whereDate('to_date', '>=', $from->toDateString())->get();

        foreach ($overlapping as $existing) {
            $halves = $session !== null && $existing->half_day_session !== null && $existing->half_day_session !== $session && $existing->from_date->isSameDay($from) && $existing->to_date->isSameDay($to);

            if (! $halves) {
                throw ValidationException::withMessages(['from_date' => "This overlaps leave already applied for ({$existing->from_date->toDateString()} to {$existing->to_date->toDateString()})."]);
            }
        }
    }

    private function chargeableDays(Employee $employee, LeaveType $type, Carbon $from, Carbon $to): float
    {
        $info = $this->resolver->range($employee, $from, $to);
        $holidays = Holiday::query()->where('company_id', $employee->company_id)->where('is_active', true)->whereDate('holiday_date', '>=', $from->toDateString())->whereDate('holiday_date', '<=', $to->toDateString())
            ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $employee->branch_id))->get()->map(fn (Holiday $holiday): string => $holiday->holiday_date->toDateString())->all();
        $days = 0.0;

        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            if ($type->count_off_days || (! in_array($day->toDateString(), $holidays, true) && ! $info[$day->toDateString()]['off'])) {
                $days++;
            }
        }

        return $days;
    }

    /**
     * @return list<string>
     */
    private function levelsFor(Employee $employee, LeaveType $type): array
    {
        $policy = ($type->policy_id ? LeavePolicy::query()->where('is_active', true)->find($type->policy_id) : null)
            ?? LeavePolicy::query()->where('company_id', $employee->company_id)->where('is_default', true)->where('is_active', true)->first();
        $levels = $policy?->levels ?? ['manager', 'hr'];

        if ($employee->reporting_manager_id === null) {
            $levels = array_values(array_diff($levels, ['manager']));
        }

        return $levels === [] ? ['hr'] : array_values($levels);
    }
}
