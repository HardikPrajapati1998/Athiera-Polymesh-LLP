<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\PayrollAdjustment;
use App\Modules\HRMS\Models\PayrollRun;
use App\Modules\HRMS\Models\SalaryAdvance;
use App\Modules\HRMS\Support\EmployeeAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One-off bonuses, incentives and deductions for a payroll month, and salary advances recovered in instalments.
 */
class PayrollAdjustmentService
{
    public function __construct(private AuditLogger $auditLogger, private EmployeeAccess $access) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = PayrollAdjustment::query()->with('employee:id,employee_code,first_name,middle_name,last_name')->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        foreach (['employee_id', 'type'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        if (filled($params['period'] ?? null)) {
            $query->whereDate('period', Carbon::createFromFormat('Y-m', $params['period'])->startOfMonth()->toDateString());
        }

        return $query->latest('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    /**
     * @param  array{employee_id: int, period: string, type: string, amount: numeric, description: string}  $data
     */
    public function create(User $actor, array $data): PayrollAdjustment
    {
        $employee = $this->hrEmployee($actor, $data['employee_id']);
        $period = Carbon::createFromFormat('Y-m', $data['period'])->startOfMonth();
        $this->assertOpen($employee, $period);

        $adjustment = PayrollAdjustment::query()->create(['employee_id' => $employee->getKey(), 'period' => $period->toDateString(), 'type' => $data['type'], 'amount' => $data['amount'], 'description' => $data['description']]);
        $this->auditLogger->record($actor, 'hrms.payroll-adjustment.created', $employee, [], ['period' => $period->format('Y-m'), 'type' => $data['type'], 'amount' => $data['amount']]);

        return $adjustment->load('employee:id,employee_code,first_name,middle_name,last_name');
    }

    public function delete(User $actor, PayrollAdjustment $adjustment): void
    {
        if ($adjustment->payroll_item_id !== null) {
            throw ValidationException::withMessages(['adjustment' => 'This adjustment has been paid and cannot be deleted.']);
        }

        $this->assertOpen($adjustment->employee, $adjustment->period);
        $adjustment->delete();
        $this->auditLogger->record($actor, 'hrms.payroll-adjustment.deleted', $adjustment->employee, ['period' => $adjustment->period->format('Y-m'), 'amount' => $adjustment->amount]);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function advances(User $user, array $params): LengthAwarePaginator
    {
        $query = SalaryAdvance::query()->with('employee:id,employee_code,first_name,middle_name,last_name')->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        foreach (['employee_id', 'status'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        return $query->latest('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    /**
     * @param  array{employee_id: int, amount: numeric, monthly_installment: numeric, recovery_from: string, reason?: string|null}  $data
     */
    public function createAdvance(User $actor, array $data): SalaryAdvance
    {
        $employee = $this->hrEmployee($actor, $data['employee_id']);

        if ($employee->status !== 'active') {
            throw ValidationException::withMessages(['employee_id' => 'Advances can only be given to active employees.']);
        }

        if ((float) $data['monthly_installment'] > (float) $data['amount']) {
            throw ValidationException::withMessages(['monthly_installment' => 'The instalment cannot exceed the advance amount.']);
        }

        return DB::transaction(function () use ($actor, $employee, $data): SalaryAdvance {
            if (SalaryAdvance::query()->where('employee_id', $employee->getKey())->where('status', 'active')->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['employee_id' => 'Close the employee\'s running advance before giving another.']);
            }

            $advance = SalaryAdvance::query()->create([...$data, 'recovery_from' => Carbon::parse($data['recovery_from'])->startOfMonth()->toDateString(), 'status' => 'active']);
            $this->auditLogger->record($actor, 'hrms.salary-advance.created', $employee, [], ['amount' => $data['amount'], 'installment' => $data['monthly_installment']]);

            return $advance->load('employee:id,employee_code,first_name,middle_name,last_name');
        });
    }

    public function closeAdvance(User $actor, SalaryAdvance $advance): SalaryAdvance
    {
        if ($advance->status !== 'active') {
            throw ValidationException::withMessages(['status' => 'This advance is already closed.']);
        }

        $advance->update(['status' => 'closed']);
        $this->auditLogger->record($actor, 'hrms.salary-advance.closed', $advance->employee, ['status' => 'active'], ['status' => 'closed', 'balance' => $advance->balance]);

        return $advance->load('employee:id,employee_code,first_name,middle_name,last_name');
    }

    private function hrEmployee(User $actor, int $employeeId): Employee
    {
        $employee = Employee::query()->findOrFail($employeeId);

        if (! $this->access->inHrScope($actor, $employee)) {
            throw new AuthorizationException('You cannot change this employee\'s pay.');
        }

        return $employee;
    }

    private function assertOpen(Employee $employee, Carbon $period): void
    {
        $locked = PayrollRun::query()->where('company_id', $employee->company_id)->whereDate('period', $period->toDateString())->whereIn('status', ['approved', 'processed', 'locked'])->exists();

        if ($locked) {
            throw ValidationException::withMessages(['period' => 'Payroll for this month is already approved; the adjustment must go into a later month.']);
        }
    }
}
