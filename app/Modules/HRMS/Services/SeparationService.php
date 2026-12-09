<?php

namespace App\Modules\HRMS\Services;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeSalary;
use App\Modules\HRMS\Models\EmploymentHistory;
use App\Modules\HRMS\Models\LeaveTransaction;
use App\Modules\HRMS\Models\PayrollItem;
use App\Modules\HRMS\Models\SalaryAdvance;
use App\Modules\HRMS\Models\Separation;
use App\Modules\HRMS\Models\SeparationAsset;
use App\Modules\HRMS\Models\SeparationClearance;
use App\Modules\HRMS\Models\SeparationSettlementItem;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\NumberSequence;
use Dompdf\Dompdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Resignation and exit workflow: approval, notice period, clearances, assets, settlement, letters and the final status change.
 */
class SeparationService
{
    public const CLEARANCES = ['department', 'it', 'admin', 'hr', 'finance'];

    public const RELATIONS = ['employee:id,user_id,employee_code,first_name,middle_name,last_name,company_id,department_id,designation_id,joining_date,reporting_manager_id', 'employee.department:id,name', 'employee.designation:id,name', 'clearances', 'assets', 'settlementItems'];

    public function __construct(
        private AuditLogger $auditLogger,
        private EmployeeAccess $access,
        private PermissionService $permissions,
        private NumberSequence $sequence,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = Separation::query()->with(self::RELATIONS)->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        if (filter_var($params['mine'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('employee_id', $this->access->currentEmployee($user)?->getKey() ?? 0);
        }

        foreach (['status', 'employee_id', 'type'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        return $query->latest('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    public function show(Separation $separation): Separation
    {
        return $separation->load(self::RELATIONS);
    }

    /**
     * An employee resigns (no employee_id); HR may also record a termination, retirement or end of contract.
     *
     * @param  array{employee_id?: int|null, type?: string, reason: string, requested_last_day: string}  $data
     */
    public function submit(User $actor, array $data): Separation
    {
        $me = $this->access->currentEmployee($actor);
        $employee = filled($data['employee_id'] ?? null) ? Employee::query()->findOrFail($data['employee_id']) : $me;
        $type = $data['type'] ?? 'resignation';
        $own = $employee !== null && $me?->getKey() === $employee->getKey();

        if ($employee === null) {
            throw ValidationException::withMessages(['employee_id' => 'Your login is not linked to an employee record.']);
        }

        if ($own && $type !== 'resignation') {
            throw ValidationException::withMessages(['type' => 'You can only submit a resignation for yourself.']);
        }

        if (! $own && (! $actor->hasPermissionTo('hrms.separation.update') || ! $this->access->inHrScope($actor, $employee))) {
            throw new AuthorizationException('You cannot start a separation for this employee.');
        }

        if ($own && ! $actor->hasPermissionTo('hrms.separation.create')) {
            throw new AuthorizationException('You cannot submit a resignation.');
        }

        return DB::transaction(function () use ($actor, $employee, $type, $data): Separation {
            $locked = Employee::query()->lockForUpdate()->findOrFail($employee->getKey());

            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['employee_id' => 'Only an active employee can separate.']);
            }

            if (Separation::query()->where('employee_id', $locked->getKey())->whereIn('status', ['submitted', 'approved'])->exists()) {
                throw ValidationException::withMessages(['employee_id' => 'A separation is already in progress for this employee.']);
            }

            $lastDay = Carbon::parse($data['requested_last_day']);

            if ($lastDay->lt(today())) {
                throw ValidationException::withMessages(['requested_last_day' => 'The last working day cannot be in the past.']);
            }

            $separation = Separation::query()->create([
                'employee_id' => $locked->getKey(), 'type' => $type, 'reason' => $data['reason'], 'requested_by' => $actor->getKey(),
                'submitted_on' => today(), 'notice_days' => app(SettingsService::class)->int('separation.notice_days'), 'requested_last_day' => $lastDay, 'status' => 'submitted',
            ]);
            $this->auditLogger->record($actor, 'hrms.separation.submitted', $locked, [], ['type' => $type, 'requested_last_day' => $lastDay->toDateString()]);

            app(HrmsNotifier::class)->send(app(HrmsNotifier::class)->approvers($locked, 'hrms.separation.approve'), 'separation.submitted', ['employee' => $locked->full_name, 'type' => $type, 'last_day' => $lastDay->toDateString()], ['separation_id' => $separation->getKey()], $actor);

            return $this->show($separation);
        });
    }

    /**
     * Approval starts the notice period: the employee goes "on notice" and the clearance checklist opens.
     */
    public function approve(User $actor, Separation $separation, ?string $lastDay, ?string $note): Separation
    {
        return DB::transaction(function () use ($actor, $separation, $lastDay, $note): Separation {
            $locked = $this->lock($separation);
            $this->assertCanDecide($actor, $locked);
            $this->assertStatus($locked, 'submitted', 'approved');
            $day = Carbon::parse($lastDay ?? $locked->requested_last_day);

            if ($day->lt(today())) {
                throw ValidationException::withMessages(['approved_last_day' => 'The last working day cannot be in the past.']);
            }

            $locked->update(['status' => 'approved', 'approved_last_day' => $day, 'decided_by' => $actor->getKey(), 'decided_at' => now(), 'decision_note' => $note, 'previous_status' => $locked->employee->status]);

            foreach (self::CLEARANCES as $department) {
                SeparationClearance::query()->create(['separation_id' => $locked->getKey(), 'department' => $department]);
            }

            $locked->employee->update(['status' => 'on_notice']);
            $this->history($locked->employee, 'on_notice', today()->toDateString(), ['status' => $locked->previous_status], ['status' => 'on_notice', 'last_working_day' => $day->toDateString()], $locked->type, $actor);
            $this->auditLogger->record($actor, 'hrms.separation.approved', $locked->employee, ['status' => 'submitted'], ['status' => 'approved', 'last_working_day' => $day->toDateString()]);
            app(HrmsNotifier::class)->send(app(HrmsNotifier::class)->employee($locked->employee), 'separation.decided', ['type' => $locked->type, 'status' => 'approved', 'last_day' => $day->toDateString()], ['separation_id' => $locked->getKey()], $actor);

            return $this->show($locked);
        });
    }

    public function reject(User $actor, Separation $separation, string $note): Separation
    {
        return DB::transaction(function () use ($actor, $separation, $note): Separation {
            $locked = $this->lock($separation);
            $this->assertCanDecide($actor, $locked);
            $this->assertStatus($locked, 'submitted', 'rejected');
            $locked->update(['status' => 'rejected', 'decided_by' => $actor->getKey(), 'decided_at' => now(), 'decision_note' => $note]);
            $this->auditLogger->record($actor, 'hrms.separation.rejected', $locked->employee, ['status' => 'submitted'], ['status' => 'rejected']);
            app(HrmsNotifier::class)->send(app(HrmsNotifier::class)->employee($locked->employee), 'separation.decided', ['type' => $locked->type, 'status' => 'rejected', 'last_day' => $locked->requested_last_day->toDateString()], ['separation_id' => $locked->getKey()], $actor);

            return $this->show($locked);
        });
    }

    /**
     * Withdrawal before completion restores the employee's earlier status.
     */
    public function withdraw(User $actor, Separation $separation): Separation
    {
        return DB::transaction(function () use ($actor, $separation): Separation {
            $locked = $this->lock($separation);

            if (! in_array($locked->status, ['submitted', 'approved'], true)) {
                throw ValidationException::withMessages(['status' => 'Only an open separation can be withdrawn.']);
            }

            $was = $locked->status;
            $locked->update(['status' => 'withdrawn']);

            if ($was === 'approved') {
                $locked->employee->update(['status' => $locked->previous_status ?? 'active']);
                $this->history($locked->employee, 'status_restored', today()->toDateString(), ['status' => 'on_notice'], ['status' => $locked->previous_status ?? 'active'], 'separation withdrawn', $actor);
            }

            $this->auditLogger->record($actor, 'hrms.separation.withdrawn', $locked->employee, ['status' => $was], ['status' => 'withdrawn']);

            return $this->show($locked);
        });
    }

    /**
     * @param  array{conducted_on: string, primary_reason: string, would_rehire: bool, feedback?: string|null}  $data
     */
    public function recordExitInterview(User $actor, Separation $separation, array $data): Separation
    {
        $locked = $this->lock($separation);
        $this->assertStatus($locked, 'approved', 'recorded an exit interview for');
        $locked->update(['exit_interview_on' => $data['conducted_on'], 'exit_interview' => ['primary_reason' => $data['primary_reason'], 'would_rehire' => (bool) $data['would_rehire'], 'feedback' => $data['feedback'] ?? null, 'conducted_by' => $actor->getKey()]]);
        $this->auditLogger->record($actor, 'hrms.separation.exit-interview', $locked->employee, [], ['conducted_on' => $data['conducted_on']]);

        return $this->show($locked);
    }

    /**
     * @param  array{name: string, asset_tag?: string|null}  $data
     */
    public function addAsset(User $actor, Separation $separation, array $data): Separation
    {
        $locked = $this->lock($separation);
        $this->assertStatus($locked, 'approved', 'given assets');
        $locked->assets()->create(['name' => $data['name'], 'asset_tag' => $data['asset_tag'] ?? null]);
        $this->auditLogger->record($actor, 'hrms.separation.asset-added', $locked->employee, [], ['asset' => $data['name']]);

        return $this->show($locked);
    }

    /**
     * @param  array{status: string, returned_on?: string|null, note?: string|null}  $data
     */
    public function updateAsset(User $actor, Separation $separation, SeparationAsset $asset, array $data): Separation
    {
        abort_unless($asset->separation_id === $separation->getKey(), 404);
        $this->assertStatus($separation, 'approved', 'changed assets of');

        if ($data['status'] === 'returned' && blank($data['returned_on'] ?? null)) {
            throw ValidationException::withMessages(['returned_on' => 'Enter the date the asset was returned.']);
        }

        if (in_array($data['status'], ['missing', 'waived'], true) && blank($data['note'] ?? null)) {
            throw ValidationException::withMessages(['note' => 'Explain why the asset is missing or waived.']);
        }

        $asset->update(['status' => $data['status'], 'returned_on' => $data['status'] === 'returned' ? $data['returned_on'] : null, 'note' => $data['note'] ?? null]);
        $this->auditLogger->record($actor, 'hrms.separation.asset-updated', $separation->employee, [], ['asset' => $asset->name, 'status' => $data['status']]);

        return $this->show($separation);
    }

    /**
     * Clears one department's checklist item. Admin clearance needs every asset resolved; finance is cleared by approving the settlement.
     */
    public function clear(User $actor, Separation $separation, string $department, ?string $note): Separation
    {
        return DB::transaction(function () use ($actor, $separation, $department, $note): Separation {
            $locked = $this->lock($separation);
            $this->assertStatus($locked, 'approved', 'cleared');
            $clearance = $locked->clearances()->where('department', $department)->lockForUpdate()->first();

            if ($clearance === null) {
                throw ValidationException::withMessages(['department' => 'Unknown clearance department.']);
            }

            if ($department === 'finance') {
                throw ValidationException::withMessages(['department' => 'Finance is cleared by approving the final settlement.']);
            }

            if ($clearance->status === 'cleared') {
                throw ValidationException::withMessages(['department' => 'This department has already cleared the employee.']);
            }

            if ($department === 'admin' && $locked->assets()->where('status', 'issued')->exists()) {
                throw ValidationException::withMessages(['department' => 'Every asset must be returned, waived or marked missing before admin clearance.']);
            }

            $clearance->update(['status' => 'cleared', 'note' => $note, 'cleared_by' => $actor->getKey(), 'cleared_at' => now()]);
            $this->auditLogger->record($actor, 'hrms.separation.cleared', $locked->employee, [], ['department' => $department]);

            return $this->show($locked);
        });
    }

    /**
     * Rebuilds the automatic settlement lines: salary for the last month (when payroll has not paid it), advance recovery.
     * Leave encashment is a manual line; the balance is shown to help HR decide.
     */
    public function calculateSettlement(User $actor, Separation $separation): Separation
    {
        return DB::transaction(function () use ($actor, $separation): Separation {
            $locked = $this->lock($separation);
            $this->assertStatus($locked, 'approved', 'settled');
            $this->assertSettlementOpen($locked);
            $locked->settlementItems()->where('source', 'auto')->delete();
            $last = $locked->approved_last_day;
            $employee = $locked->employee;
            $monthStart = $last->copy()->startOfMonth();
            $salary = EmployeeSalary::query()->where('employee_id', $employee->getKey())->whereDate('effective_from', '<=', $last->toDateString())->orderByDesc('effective_from')->first();

            if ($salary !== null && ! PayrollItem::query()->where('employee_id', $employee->getKey())->whereDate('period', $monthStart->toDateString())->exists()) {
                $from = $employee->joining_date->gt($monthStart) ? $employee->joining_date : $monthStart;
                $days = $from->diffInDays($last) + 1;
                $amount = round((float) $salary->monthly_gross / $monthStart->daysInMonth * $days, 2);
                $locked->settlementItems()->create(['kind' => 'earning', 'label' => "Salary for {$days} day(s) of ".$monthStart->format('M Y'), 'amount' => $amount, 'source' => 'auto']);
            }

            foreach (SalaryAdvance::query()->where('employee_id', $employee->getKey())->where('status', 'active')->get() as $advance) {
                if ($advance->balance > 0) {
                    $locked->settlementItems()->create(['kind' => 'deduction', 'label' => 'Salary advance recovery', 'amount' => $advance->balance, 'source' => 'auto']);
                }
            }

            $this->auditLogger->record($actor, 'hrms.separation.settlement-calculated', $employee, [], ['items' => $locked->settlementItems()->count()]);

            return $this->show($locked);
        });
    }

    /**
     * @param  array{kind: string, label: string, amount: numeric}  $data
     */
    public function addSettlementItem(User $actor, Separation $separation, array $data): Separation
    {
        $locked = $this->lock($separation);
        $this->assertStatus($locked, 'approved', 'settled');
        $this->assertSettlementOpen($locked);
        $locked->settlementItems()->create([...$data, 'source' => 'manual']);
        $this->auditLogger->record($actor, 'hrms.separation.settlement-item-added', $locked->employee, [], ['kind' => $data['kind'], 'label' => $data['label'], 'amount' => $data['amount']]);

        return $this->show($locked);
    }

    public function removeSettlementItem(User $actor, Separation $separation, SeparationSettlementItem $item): Separation
    {
        abort_unless($item->separation_id === $separation->getKey(), 404);
        $this->assertSettlementOpen($separation);
        $item->delete();
        $this->auditLogger->record($actor, 'hrms.separation.settlement-item-removed', $separation->employee, ['label' => $item->label, 'amount' => $item->amount], []);

        return $this->show($separation);
    }

    /**
     * Finance approves the settlement; this fixes the figures and clears the finance checklist item.
     */
    public function approveSettlement(User $actor, Separation $separation): Separation
    {
        return DB::transaction(function () use ($actor, $separation): Separation {
            $locked = $this->lock($separation);
            $this->assertStatus($locked, 'approved', 'settled');
            $this->assertSettlementOpen($locked);

            if ($this->access->isSelf($actor, $locked->employee) && ! $this->permissions->isSuperAdministrator($actor)) {
                throw new AuthorizationException('You cannot approve your own settlement.');
            }

            if ($locked->settlementItems()->doesntExist()) {
                throw ValidationException::withMessages(['settlement' => 'Calculate or add settlement lines before approving.']);
            }

            $items = $locked->settlementItems()->get();
            $net = round((float) $items->where('kind', 'earning')->sum('amount') - (float) $items->where('kind', 'deduction')->sum('amount'), 2);
            $locked->update(['settlement_status' => 'approved', 'settlement_net' => $net, 'settlement_approved_by' => $actor->getKey(), 'settlement_approved_at' => now()]);
            $locked->clearances()->where('department', 'finance')->update(['status' => 'cleared', 'note' => 'Final settlement approved', 'cleared_by' => $actor->getKey(), 'cleared_at' => now()]);
            $this->auditLogger->record($actor, 'hrms.separation.settlement-approved', $locked->employee, [], ['net' => $net]);

            return $this->show($locked);
        });
    }

    /**
     * Completes the exit: the employee is separated, the login is deactivated, advances are closed and letters become available.
     */
    public function complete(User $actor, Separation $separation): Separation
    {
        return DB::transaction(function () use ($actor, $separation): Separation {
            $locked = $this->lock($separation);
            $this->assertStatus($locked, 'approved', 'completed');

            if ($locked->approved_last_day->isFuture()) {
                throw ValidationException::withMessages(['status' => 'The employee is serving notice until '.$locked->approved_last_day->toDateString().'.']);
            }

            if ($locked->clearances()->where('status', '!=', 'cleared')->exists()) {
                throw ValidationException::withMessages(['status' => 'Every department must clear the employee first.']);
            }

            if ($locked->settlement_status !== 'approved') {
                throw ValidationException::withMessages(['status' => 'The final settlement must be approved first.']);
            }

            if ($locked->assets()->where('status', 'issued')->exists()) {
                throw ValidationException::withMessages(['status' => 'Some assets have not been returned.']);
            }

            $employee = $locked->employee;
            $employee->update(['status' => 'separated']);
            SalaryAdvance::query()->where('employee_id', $employee->getKey())->where('status', 'active')->get()->each(fn (SalaryAdvance $advance) => $advance->update(['recovered' => $advance->amount, 'status' => 'closed']));

            if ($employee->user !== null) {
                $employee->user->forceFill(['is_active' => false, 'deactivated_at' => now()])->save();
                $employee->user->tokens()->delete();
            }

            $locked->update([
                'status' => 'completed', 'completed_at' => now(), 'completed_by' => $actor->getKey(),
                'relieving_letter_no' => $this->sequence->next('relieving-letter', 'RL-', 5), 'experience_letter_no' => $this->sequence->next('experience-letter', 'EL-', 5),
            ]);
            $this->history($employee, 'separated', $locked->approved_last_day->toDateString(), ['status' => 'on_notice'], ['status' => 'separated', 'type' => $locked->type], $locked->reason, $actor);
            $this->auditLogger->record($actor, 'hrms.separation.completed', $employee, ['status' => 'approved'], ['status' => 'completed']);

            return $this->show($locked);
        });
    }

    public function letterPdf(User $actor, Separation $separation, string $type): string
    {
        if ($separation->status !== 'completed') {
            throw ValidationException::withMessages(['status' => 'Letters are available after the separation is completed.']);
        }

        $separation->load(['employee.department', 'employee.designation', 'employee.company']);
        $employee = $separation->employee;
        $dompdf = new Dompdf(['isRemoteEnabled' => false, 'isPhpEnabled' => false]);
        $dompdf->loadHtml(view($type === 'experience' ? 'hrms.experience-letter' : 'hrms.relieving-letter', ['separation' => $separation, 'employee' => $employee, 'company' => $employee->company])->render());
        $dompdf->setPaper('A4');
        $dompdf->render();
        $this->auditLogger->record($actor, "hrms.separation.{$type}-letter-downloaded", $employee, [], ['number' => $type === 'experience' ? $separation->experience_letter_no : $separation->relieving_letter_no]);

        return $dompdf->output();
    }

    /**
     * Leave days the employee still holds this year, to inform the leave encashment decision.
     */
    public function leaveBalanceDays(Employee $employee): float
    {
        return round((float) LeaveTransaction::query()->where('employee_id', $employee->getKey())->where('year', today()->year)->sum('days'), 2);
    }

    private function lock(Separation $separation): Separation
    {
        return Separation::query()->lockForUpdate()->with('employee.user')->findOrFail($separation->getKey());
    }

    private function assertStatus(Separation $separation, string $expected, string $verb): void
    {
        if ($separation->status !== $expected) {
            throw ValidationException::withMessages(['status' => "Only a separation in the {$expected} state can be {$verb}."]);
        }
    }

    private function assertSettlementOpen(Separation $separation): void
    {
        if ($separation->settlement_status === 'approved') {
            throw ValidationException::withMessages(['settlement' => 'The final settlement is already approved.']);
        }
    }

    /**
     * A decision-maker approves or rejects a request: a manager of the employee or HR, never the employee themself.
     */
    private function assertCanDecide(User $actor, Separation $separation): void
    {
        if ($this->access->isSelf($actor, $separation->employee) && ! $this->permissions->isSuperAdministrator($actor)) {
            throw new AuthorizationException('You cannot decide your own separation.');
        }
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function history(Employee $employee, string $type, string $date, array $old, array $new, ?string $reason, User $actor): void
    {
        EmploymentHistory::query()->create(['employee_id' => $employee->getKey(), 'change_type' => $type, 'effective_date' => $date, 'old_values' => $old, 'new_values' => $new, 'reason' => $reason, 'created_by' => $actor->getKey()]);
    }
}
