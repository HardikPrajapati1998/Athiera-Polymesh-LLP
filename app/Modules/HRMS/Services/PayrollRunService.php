<?php

namespace App\Modules\HRMS\Services;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeSalary;
use App\Modules\HRMS\Models\LeaveType;
use App\Modules\HRMS\Models\PayrollAdjustment;
use App\Modules\HRMS\Models\PayrollItem;
use App\Modules\HRMS\Models\PayrollRun;
use App\Modules\HRMS\Models\Payslip;
use App\Modules\HRMS\Models\SalaryAdvance;
use App\Modules\HRMS\Models\StatutoryPolicy;
use App\Modules\HRMS\Support\HrmsAccessScope;
use App\Modules\HRMS\Support\PayrollCalculator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payroll workflow: draft → calculated → validated → hr_review → approved → processed → locked.
 * Each employee has at most one item per month, approved months can no longer change, and every step is audited.
 */
class PayrollRunService
{
    public const EDITABLE = ['draft', 'calculated', 'validated'];

    public function __construct(
        private AuditLogger $auditLogger,
        private HrmsAccessScope $scope,
        private PayrollCalculator $calculator,
        private AttendanceSummaryService $attendance,
        private PermissionService $permissions,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = $this->scope->constrain(PayrollRun::query(), $user, 'company_id')->with('company:id,name,code');

        foreach (['status', 'company_id'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        return $query->orderByDesc('period')->orderByDesc('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function items(PayrollRun $run, array $params): LengthAwarePaginator
    {
        $query = $run->items()->with(['employee:id,employee_code,first_name,middle_name,last_name,department_id', 'employee.department:id,name']);

        if (filled($params['search'] ?? null)) {
            $term = '%'.addcslashes(trim((string) $params['search']), '%_\\').'%';
            $query->whereHas('employee', fn (Builder $employee) => $employee->where('employee_code', 'like', $term)->orWhere('first_name', 'like', $term)->orWhere('last_name', 'like', $term));
        }

        return $query->orderBy('employee_id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    public function create(User $actor, int $companyId, string $period, ?string $note = null): PayrollRun
    {
        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        $month = Carbon::createFromFormat('Y-m', $period)->startOfMonth();

        if ($month->copy()->endOfMonth()->gte(now()->startOfDay())) {
            throw ValidationException::withMessages(['period' => 'Payroll can only be prepared for a month that has fully ended.']);
        }

        if (PayrollRun::query()->where('company_id', $companyId)->whereDate('period', $month->toDateString())->exists()) {
            throw ValidationException::withMessages(['period' => 'A payroll run already exists for this company and month.']);
        }

        $run = PayrollRun::query()->create(['company_id' => $companyId, 'period' => $month->toDateString(), 'status' => 'draft', 'note' => $note]);
        $this->auditLogger->record($actor, 'hrms.payroll.created', $run, [], ['period' => $month->format('Y-m')]);

        return $run->load('company:id,name,code');
    }

    public function delete(User $actor, PayrollRun $run): void
    {
        if ($run->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only a draft payroll run can be deleted.']);
        }

        $run->delete();
        $this->auditLogger->record($actor, 'hrms.payroll.deleted', $run, ['period' => $run->period->format('Y-m')]);
    }

    public function calculate(User $actor, PayrollRun $run): PayrollRun
    {
        return $this->locked($run, function (PayrollRun $locked) use ($actor): PayrollRun {
            $this->assertStatus($locked, self::EDITABLE, 'Only a draft, calculated or validated run can be recalculated.');
            $month = $locked->period->copy()->startOfMonth();
            $end = $month->copy()->endOfMonth();
            $policies = $this->policies($locked->company_id, $end);
            $unpaidLeave = LeaveType::query()->where('company_id', $locked->company_id)->where('is_paid', false)->pluck('name')->all();
            $locked->items()->delete();
            $skipped = [];
            $totals = ['gross' => 0.0, 'deductions' => 0.0, 'net' => 0.0, 'employer' => 0.0];
            $count = 0;

            $employees = Employee::query()->where('company_id', $locked->company_id)->whereIn('status', ['active', 'on_notice'])->whereDate('joining_date', '<=', $end->toDateString())->with('bankDetail')->orderBy('id')->get();

            foreach ($employees as $employee) {
                $structure = $this->structure($employee, $month, $end);

                if ($structure === null) {
                    $skipped[] = ['employee' => $employee->employee_code, 'reason' => 'No salary structure in effect'];

                    continue;
                }

                $attendance = $this->attendance->monthTotals($employee, $month, $unpaidLeave);
                $adjustments = PayrollAdjustment::query()->where('employee_id', $employee->getKey())->whereDate('period', $month->toDateString())->whereNull('payroll_item_id')->get();
                $advances = SalaryAdvance::query()->where('employee_id', $employee->getKey())->where('status', 'active')->whereDate('recovery_from', '<=', $month->toDateString())->get();
                $result = $this->calculator->calculate([
                    'components' => $structure['components'], 'calendar_days' => $month->daysInMonth, 'payable_days' => (float) $attendance['payable_days'],
                    'overtime_minutes' => (int) $attendance['overtime_minutes'],
                    'adjustments' => $adjustments->map(fn (PayrollAdjustment $adjustment): array => ['type' => $adjustment->type, 'amount' => (float) $adjustment->amount, 'description' => $adjustment->description])->all(),
                    'advances' => $advances->map(fn (SalaryAdvance $advance): array => ['id' => $advance->getKey(), 'installment' => (float) $advance->monthly_installment, 'balance' => $advance->balance])->all(),
                    'policies' => array_map(fn (StatutoryPolicy $policy): array => $policy->config, $policies),
                ]);
                $warnings = $result['warnings'];

                if ($employee->bankDetail === null) {
                    $warnings[] = 'No bank details on file.';
                }

                if ((int) $attendance['pending_approval'] > 0 || (int) $attendance['incomplete'] > 0) {
                    $warnings[] = ($attendance['pending_approval'] + $attendance['incomplete']).' attendance day(s) are pending or incomplete and counted as unpaid.';
                }

                $locked->items()->create([
                    'employee_id' => $employee->getKey(), 'period' => $month->toDateString(), 'calendar_days' => $month->daysInMonth, 'payable_days' => $attendance['payable_days'], 'lop_days' => $result['lop_days'],
                    'overtime_minutes' => $attendance['overtime_minutes'], 'gross' => $result['gross'], 'total_deductions' => $result['total_deductions'], 'net' => $result['net'], 'employer_contribution' => $result['employer_total'],
                    'earnings' => $result['earnings'], 'deductions' => $result['deductions'], 'employer' => $result['employer'], 'warnings' => $warnings,
                    'snapshot' => ['salary_id' => $structure['salary_ids'], 'attendance' => $attendance, 'advance_recoveries' => $result['advance_recoveries'], 'adjustment_ids' => $adjustments->pluck('id')->all(),
                        'policies' => array_map(fn (StatutoryPolicy $policy): array => ['id' => $policy->getKey(), 'effective_from' => $policy->effective_from->toDateString(), 'config' => $policy->config], $policies)],
                ]);
                $totals['gross'] += $result['gross'];
                $totals['deductions'] += $result['total_deductions'];
                $totals['net'] += $result['net'];
                $totals['employer'] += $result['employer_total'];
                $count++;
            }

            $locked->update([
                'status' => 'calculated', 'employee_count' => $count, 'total_gross' => $totals['gross'], 'total_deductions' => $totals['deductions'], 'total_net' => $totals['net'],
                'total_employer_cost' => $totals['gross'] + $totals['employer'], 'validation' => ['skipped' => $skipped], 'calculated_by' => $actor->getKey(), 'calculated_at' => now(), 'reviewed_by' => null, 'reviewed_at' => null,
            ]);
            $this->auditLogger->record($actor, 'hrms.payroll.calculated', $locked, [], ['employees' => $count, 'net' => round($totals['net'], 2), 'skipped' => count($skipped)]);

            return $locked->load('company:id,name,code');
        });
    }

    public function validate(User $actor, PayrollRun $run): PayrollRun
    {
        return $this->locked($run, function (PayrollRun $locked) use ($actor): PayrollRun {
            $this->assertStatus($locked, ['calculated', 'validated'], 'Calculate the payroll before validating it.');
            $errors = [];
            $warnings = [];

            if ($locked->employee_count === 0) {
                $errors[] = 'The run has no employees.';
            }

            foreach ($locked->items()->with('employee:id,employee_code')->get() as $item) {
                $code = $item->employee->employee_code;

                if ($item->net < 0) {
                    $errors[] = "{$code}: net pay is negative.";
                }

                foreach ($item->warnings ?? [] as $warning) {
                    $warnings[] = "{$code}: {$warning}";
                }
            }

            foreach ($locked->validation['skipped'] ?? [] as $skipped) {
                $warnings[] = "{$skipped['employee']}: excluded — {$skipped['reason']}.";
            }

            $locked->update(['validation' => ['errors' => $errors, 'warnings' => $warnings, 'skipped' => $locked->validation['skipped'] ?? []], 'status' => $errors === [] ? 'validated' : 'calculated']);
            $this->auditLogger->record($actor, 'hrms.payroll.validated', $locked, [], ['errors' => count($errors), 'warnings' => count($warnings)]);

            if ($errors !== []) {
                throw ValidationException::withMessages(['status' => $errors]);
            }

            return $locked->load('company:id,name,code');
        });
    }

    public function review(User $actor, PayrollRun $run): PayrollRun
    {
        return $this->transition($actor, $run, ['validated'], 'hr_review', 'review', 'Validate the payroll before sending it for HR review.', ['reviewed_by' => $actor->getKey(), 'reviewed_at' => now()]);
    }

    public function approve(User $actor, PayrollRun $run): PayrollRun
    {
        return $this->locked($run, function (PayrollRun $locked) use ($actor): PayrollRun {
            $this->assertStatus($locked, ['hr_review'], 'Only a run that is in HR review can be approved.');

            if ($locked->calculated_by === $actor->getKey() && ! $this->permissions->isSuperAdministrator($actor)) {
                throw ValidationException::withMessages(['status' => 'The person who calculated the payroll cannot approve it.']);
            }

            $locked->update(['status' => 'approved', 'approved_by' => $actor->getKey(), 'approved_at' => now()]);
            $this->auditLogger->record($actor, 'hrms.payroll.approved', $locked, ['status' => 'hr_review'], ['status' => 'approved', 'net' => $locked->total_net]);

            return $locked->load('company:id,name,code');
        });
    }

    public function reopen(User $actor, PayrollRun $run, ?string $note): PayrollRun
    {
        return $this->locked($run, function (PayrollRun $locked) use ($actor, $note): PayrollRun {
            $this->assertStatus($locked, ['validated', 'hr_review'], 'Only a validated run or a run in HR review can be sent back.');
            $status = $locked->status;
            $locked->update(['status' => 'calculated', 'reviewed_by' => null, 'reviewed_at' => null]);
            $this->auditLogger->record($actor, 'hrms.payroll.reopened', $locked, ['status' => $status], ['status' => 'calculated'], ['note' => $note]);

            return $locked->load('company:id,name,code');
        });
    }

    /**
     * Pays the run: creates payslips, recovers advances and marks adjustments as paid.
     */
    public function process(User $actor, PayrollRun $run): PayrollRun
    {
        return $this->locked($run, function (PayrollRun $locked) use ($actor): PayrollRun {
            $this->assertStatus($locked, ['approved'], 'Only an approved run can be processed.');

            foreach ($locked->items()->with('employee:id,employee_code')->get() as $item) {
                Payslip::query()->create(['payroll_item_id' => $item->getKey(), 'employee_id' => $item->employee_id, 'period' => $item->period->toDateString(), 'number' => 'PS-'.$item->period->format('Ym').'-'.$item->employee->employee_code, 'generated_at' => now()]);

                foreach ($item->snapshot['advance_recoveries'] ?? [] as $advanceId => $amount) {
                    $advance = SalaryAdvance::query()->lockForUpdate()->find($advanceId);
                    $recovered = round((float) $advance->recovered + $amount, 2);
                    $advance->update(['recovered' => $recovered, 'status' => $recovered >= (float) $advance->amount ? 'closed' : 'active']);
                }

                PayrollAdjustment::query()->whereIn('id', $item->snapshot['adjustment_ids'] ?? [])->update(['payroll_item_id' => $item->getKey()]);
            }

            $locked->update(['status' => 'processed', 'processed_by' => $actor->getKey(), 'processed_at' => now()]);
            $this->auditLogger->record($actor, 'hrms.payroll.processed', $locked, ['status' => 'approved'], ['status' => 'processed', 'payslips' => $locked->employee_count]);

            foreach ($locked->items()->with('employee.user')->get() as $item) {
                app(HrmsNotifier::class)->send(app(HrmsNotifier::class)->employee($item->employee), 'payroll.processed', ['period' => $locked->period->format('F Y')], ['payroll_run_id' => $locked->getKey()], $actor);
            }

            return $locked->load('company:id,name,code');
        });
    }

    public function lock(User $actor, PayrollRun $run): PayrollRun
    {
        return $this->transition($actor, $run, ['processed'], 'locked', 'locked', 'Only a processed run can be locked.', ['locked_by' => $actor->getKey(), 'locked_at' => now()]);
    }

    /**
     * An authorised manual correction to one employee's net pay, with a mandatory reason and an audit entry.
     */
    public function adjustItem(User $actor, PayrollItem $item, float $amount, string $reason): PayrollItem
    {
        return DB::transaction(function () use ($actor, $item, $amount, $reason): PayrollItem {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($item->run_id);
            $this->assertStatus($run, ['calculated', 'validated', 'hr_review'], 'Corrections can only be made before the run is approved.');
            $old = $item->only(['manual_adjustment', 'net']);
            $base = round($item->net - $item->manual_adjustment, 2);
            $net = round($base + $amount, 2);

            if ($net < 0) {
                throw ValidationException::withMessages(['amount' => 'The correction would make net pay negative.']);
            }

            $item->update(['manual_adjustment' => $amount, 'adjustment_reason' => $reason, 'net' => $net]);
            $run->update(['total_net' => $run->items()->sum('net'), 'status' => 'calculated', 'reviewed_by' => null, 'reviewed_at' => null]);
            $this->auditLogger->record($actor, 'hrms.payroll.item-adjusted', $item->employee, $old, $item->only(['manual_adjustment', 'net']), ['reason' => $reason, 'period' => $item->period->format('Y-m')]);

            return $item->load('employee:id,employee_code,first_name,middle_name,last_name');
        });
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $extra
     */
    private function transition(User $actor, PayrollRun $run, array $from, string $to, string $action, string $message, array $extra = []): PayrollRun
    {
        return $this->locked($run, function (PayrollRun $locked) use ($actor, $from, $to, $action, $message, $extra): PayrollRun {
            $this->assertStatus($locked, $from, $message);
            $old = $locked->status;
            $locked->update(['status' => $to, ...$extra]);
            $this->auditLogger->record($actor, "hrms.payroll.{$action}", $locked, ['status' => $old], ['status' => $to]);

            return $locked->load('company:id,name,code');
        });
    }

    private function locked(PayrollRun $run, callable $callback): PayrollRun
    {
        return DB::transaction(fn (): PayrollRun => $callback(PayrollRun::query()->lockForUpdate()->findOrFail($run->getKey())));
    }

    /**
     * @param  list<string>  $allowed
     */
    private function assertStatus(PayrollRun $run, array $allowed, string $message): void
    {
        if (! in_array($run->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    /**
     * The policy of each type in force on the last day of the month.
     *
     * @return array<string, StatutoryPolicy>
     */
    private function policies(int $companyId, Carbon $end): array
    {
        $policies = [];

        foreach (StatutoryPolicyService::TYPES as $type) {
            $policy = StatutoryPolicy::query()->where('company_id', $companyId)->where('type', $type)->where('is_active', true)->whereDate('effective_from', '<=', $end->toDateString())->orderByDesc('effective_from')->first();

            if ($policy !== null) {
                $policies[$type] = $policy;
            }
        }

        return $policies;
    }

    /**
     * Salary components for the month. A revision inside the month is blended by the days each structure applied.
     *
     * @return array{components: list<array<string, mixed>>, salary_ids: list<int>}|null
     */
    private function structure(Employee $employee, Carbon $month, Carbon $end): ?array
    {
        $salaries = EmployeeSalary::query()->with('items.component')->where('employee_id', $employee->getKey())->whereDate('effective_from', '<=', $end->toDateString())->orderBy('effective_from')->get();
        $baseline = $salaries->filter(fn (EmployeeSalary $salary): bool => $salary->effective_from->lte($month))->last();
        $applicable = $salaries->filter(fn (EmployeeSalary $salary): bool => $salary->effective_from->gt($month))->prepend($baseline)->filter()->values();

        if ($applicable->isEmpty()) {
            return null;
        }

        $days = $month->daysInMonth;
        $segments = $applicable->map(function (EmployeeSalary $salary, int $index) use ($applicable, $month, $end): array {
            $from = $index === 0 ? $month : $salary->effective_from;
            $next = $applicable->get($index + 1);
            $to = $next ? $next->effective_from->copy()->subDay() : $end;

            return ['salary' => $salary, 'days' => (int) $from->diffInDays($to) + 1];
        });
        $components = [];

        foreach ($segments as $segment) {
            foreach ($segment['salary']->items as $item) {
                $component = $item->component;
                $components[$component->getKey()] ??= ['id' => $component->getKey(), 'name' => $component->name, 'code' => $component->code, 'type' => $component->type, 'is_basic' => $component->is_basic, 'is_pf_wage' => $component->is_pf_wage, 'is_esi_wage' => $component->is_esi_wage, 'is_taxable' => $component->is_taxable, 'amount' => 0.0];
                $components[$component->getKey()]['amount'] += (float) $item->amount * $segment['days'] / $days;
            }
        }

        return ['components' => array_values(array_map(fn (array $component): array => [...$component, 'amount' => round($component['amount'], 2)], $components)), 'salary_ids' => $segments->pluck('salary.id')->all()];
    }
}
