<?php

namespace App\Modules\HRMS\Services;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Shift;
use App\Modules\HRMS\Models\ShiftChangeRequest;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\ShiftResolver;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShiftRequestService
{
    public function __construct(
        private AuditLogger $auditLogger,
        private EmployeeAccess $access,
        private ShiftResolver $resolver,
        private ShiftAssignmentService $assignments,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = ShiftChangeRequest::query()
            ->with(['employee:id,employee_code,first_name,middle_name,last_name', 'fromShift:id,name,code', 'toShift:id,name,code'])
            ->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        foreach (['status', 'employee_id'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        if (filter_var($params['mine'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('employee_id', $this->access->currentEmployee($user)?->getKey() ?? 0);
        }

        return $query->latest('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function request(User $user, array $data): ShiftChangeRequest
    {
        $employee = $this->access->currentEmployee($user);

        if ($employee === null) {
            throw ValidationException::withMessages(['to_shift_id' => 'Your account is not linked to an employee record.']);
        }

        return DB::transaction(function () use ($employee, $data, $user): ShiftChangeRequest {
            $from = Carbon::parse($data['effective_from'])->startOfDay();
            $to = filled($data['effective_to'] ?? null) ? Carbon::parse($data['effective_to'])->startOfDay() : null;
            $target = Shift::query()->where('is_active', true)->where('company_id', $employee->company_id)->find($data['to_shift_id']);

            if ($target === null) {
                throw ValidationException::withMessages(['to_shift_id' => 'Choose an active shift of your company.']);
            }

            if ($from->lt(now()->startOfDay()) || ($to !== null && $to->lt($from))) {
                throw ValidationException::withMessages(['effective_from' => 'The change must start today or later and end on or after its start.']);
            }

            $current = $this->resolver->forDate($employee, $from);

            if ($current?->getKey() === $target->getKey()) {
                throw ValidationException::withMessages(['to_shift_id' => 'You are already on this shift for that date.']);
            }

            if (ShiftChangeRequest::query()->where('employee_id', $employee->getKey())->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['to_shift_id' => 'You already have a pending shift change request.']);
            }

            $request = ShiftChangeRequest::query()->create([
                'employee_id' => $employee->getKey(), 'from_shift_id' => $current?->getKey(), 'to_shift_id' => $target->getKey(),
                'effective_from' => $from->toDateString(), 'effective_to' => $to?->toDateString(), 'reason' => $data['reason'], 'status' => 'pending',
            ]);
            $this->auditLogger->record($user, 'hrms.shift-request.created', $employee, [], ['to_shift' => $target->code, 'from' => $from->toDateString()]);

            return $this->load($request);
        });
    }

    public function decide(ShiftChangeRequest $request, string $action, User $actor, ?string $note = null): ShiftChangeRequest
    {
        return DB::transaction(function () use ($request, $action, $actor, $note): ShiftChangeRequest {
            $locked = ShiftChangeRequest::query()->lockForUpdate()->findOrFail($request->getKey());

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'This request has already been decided.']);
            }

            if ($this->access->isSelf($actor, $locked->employee) && ! app(PermissionService::class)->isSuperAdministrator($actor)) {
                throw ValidationException::withMessages(['status' => 'You cannot decide your own request.']);
            }

            if ($action === 'reject' && blank($note)) {
                throw ValidationException::withMessages(['note' => 'A reason is required to reject a request.']);
            }

            if ($action === 'approve') {
                $this->assignments->create($locked->employee, $locked->toShift, $locked->effective_from->toDateString(), $locked->effective_to?->toDateString(), 'change_request');
            }

            $locked->update(['status' => $action === 'approve' ? 'approved' : 'rejected', 'decided_by' => $actor->getKey(), 'decided_at' => now(), 'decision_note' => $note]);
            $this->auditLogger->record($actor, "hrms.shift-request.{$action}", $locked->employee, [], ['status' => $locked->status], ['note' => $note]);

            return $this->load($locked);
        });
    }

    public function cancel(ShiftChangeRequest $request, User $actor): ShiftChangeRequest
    {
        if ($request->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'Only a pending request can be cancelled.']);
        }

        $request->update(['status' => 'cancelled']);
        $this->auditLogger->record($actor, 'hrms.shift-request.cancelled', $request->employee, ['status' => 'pending'], ['status' => 'cancelled']);

        return $this->load($request);
    }

    private function load(ShiftChangeRequest $request): ShiftChangeRequest
    {
        return $request->load(['employee:id,employee_code,first_name,middle_name,last_name', 'fromShift:id,name,code', 'toShift:id,name,code']);
    }
}
