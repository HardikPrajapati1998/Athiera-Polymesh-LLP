<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use App\Modules\HRMS\Models\Attendance;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeBankDetail;
use App\Modules\HRMS\Models\EmployeeSalary;
use App\Modules\HRMS\Models\LeaveApplication;
use App\Modules\HRMS\Models\LeaveType;
use App\Modules\HRMS\Models\PayrollAdjustment;
use App\Modules\HRMS\Models\PayrollItem;
use App\Modules\HRMS\Models\PayrollRun;
use App\Modules\HRMS\Models\Payslip;
use App\Modules\HRMS\Models\SalaryAdvance;
use App\Modules\HRMS\Models\SalaryComponent;
use App\Modules\HRMS\Models\Shift;
use App\Modules\HRMS\Models\StatutoryPolicy;
use App\Modules\HRMS\Models\UserScope;
use App\Modules\HRMS\Support\PayrollCalculator;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HrmsPayrollTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/hrms';

    private Company $company;

    private Branch $branch;

    private Department $department;

    private Designation $designation;

    private Shift $shift;

    private Employee $employee;

    private Employee $other;

    private User $payroll;

    private User $approver;

    private User $employeeUser;

    /** @var array<string, SalaryComponent> */
    private array $components;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
        Carbon::setTestNow('2026-12-09 09:00:00');
        $this->company = Company::query()->create(['name' => 'Company A', 'code' => 'ALP']);
        $this->branch = Branch::query()->create(['company_id' => $this->company->id, 'name' => 'HQ', 'code' => 'HQ']);
        $this->department = Department::query()->create(['company_id' => $this->company->id, 'name' => 'Finance', 'code' => 'FIN']);
        $this->designation = Designation::query()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id, 'name' => 'Accountant']);
        $this->shift = Shift::query()->create(['company_id' => $this->company->id, 'name' => 'General', 'code' => 'GEN', 'start_time' => '09:00', 'end_time' => '18:00', 'is_default' => true, 'weekly_offs' => [0]]);
        $this->employee = $this->employee(['employee_code' => 'EMP-E', 'mobile' => '9000000011']);
        $this->other = $this->employee(['employee_code' => 'EMP-O', 'mobile' => '9000000012']);
        $this->payroll = $this->userWith(['hrms.payroll.view', 'hrms.payroll.create', 'hrms.payroll.update', 'hrms.payroll.process', 'hrms.payroll.lock', 'hrms.payroll.export', 'hrms.salary.view', 'hrms.salary.manage', 'hrms.payslips.view', 'hrms.payslips.download']);
        $this->approver = $this->userWith(['hrms.payroll.view', 'hrms.payroll.approve']);
        $this->employeeUser = $this->linkedUser($this->employee, ['hrms.payslips.view', 'hrms.payslips.download']);
        $this->components = [
            'BASIC' => SalaryComponent::query()->create(['company_id' => $this->company->id, 'name' => 'Basic', 'code' => 'BASIC', 'type' => 'earning', 'is_basic' => true, 'is_pf_wage' => true]),
            'HRA' => SalaryComponent::query()->create(['company_id' => $this->company->id, 'name' => 'HRA', 'code' => 'HRA', 'type' => 'earning']),
            'SPL' => SalaryComponent::query()->create(['company_id' => $this->company->id, 'name' => 'Special', 'code' => 'SPL', 'type' => 'earning']),
            'OTH' => SalaryComponent::query()->create(['company_id' => $this->company->id, 'name' => 'Other deduction', 'code' => 'OTH', 'type' => 'deduction']),
        ];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_calculator_prorates_and_applies_configurable_statutory_rules(): void
    {
        $component = fn (string $code, string $type, float $amount, array $flags = []): array => ['id' => 1, 'name' => $code, 'code' => $code, 'type' => $type, 'is_basic' => false, 'is_pf_wage' => false, 'is_esi_wage' => true, 'is_taxable' => true, 'amount' => $amount, ...$flags];
        $input = [
            'components' => [$component('BASIC', 'earning', 20000, ['is_basic' => true, 'is_pf_wage' => true]), $component('HRA', 'earning', 10000), $component('OTH', 'deduction', 500)],
            'calendar_days' => 30, 'payable_days' => 27.0, 'overtime_minutes' => 120,
            'adjustments' => [['type' => 'bonus', 'amount' => 1000, 'description' => 'Diwali'], ['type' => 'deduction', 'amount' => 250, 'description' => 'Damage']],
            'advances' => [['id' => 7, 'installment' => 2000, 'balance' => 1500]],
            'policies' => [
                'pf' => ['employee_rate' => 12, 'employer_rate' => 12, 'wage_ceiling' => 15000],
                'pt' => ['slabs' => [['from' => 0, 'to' => 14999, 'amount' => 0], ['from' => 15000, 'to' => null, 'amount' => 200]]],
                'overtime' => ['multiplier' => 2, 'hours_per_day' => 8],
                'tds' => ['standard_deduction' => 75000, 'rebate_threshold' => 700000, 'cess_percent' => 4, 'slabs' => [['upto' => 400000, 'rate' => 0], ['upto' => 800000, 'rate' => 5], ['upto' => null, 'rate' => 10]]],
            ],
        ];
        $result = (new PayrollCalculator)->calculate($input);

        $this->assertSame(3.0, $result['lop_days']);
        $earnings = collect($result['earnings'])->pluck('amount', 'code');
        $this->assertSame(18000.0, $earnings['BASIC']);
        $this->assertSame(9000.0, $earnings['HRA']);
        $this->assertSame(333.33, $earnings['OT']);
        $this->assertSame(1000.0, $earnings['BON']);
        $this->assertSame(28333.33, $result['gross']);
        $deductions = collect($result['deductions'])->pluck('amount', 'code');
        $this->assertSame(1800.0, $deductions['PF'], 'PF wage is capped by the configured ceiling');
        $this->assertSame(200.0, $deductions['PT']);
        $this->assertSame(1500.0, $deductions['ADV'], 'advance recovery is limited to the balance');
        $this->assertSame(500.0, $deductions['OTH']);
        $this->assertSame([7 => 1500.0], $result['advance_recoveries']);
        $this->assertSame(1800.0, $result['employer'][0]['amount']);
        $this->assertSame(round(28333.33 - $result['total_deductions'], 2), $result['net']);
        $this->assertArrayNotHasKey('ESI', $deductions->all());
        $this->assertArrayNotHasKey('TDS', $deductions->all(), 'projected taxable income is below the configured rebate threshold');
    }

    public function test_esi_applies_only_below_the_configured_threshold_and_tds_rebate(): void
    {
        $calculator = new PayrollCalculator;
        $base = fn (float $basic): array => [
            'components' => [['id' => 1, 'name' => 'Basic', 'code' => 'BASIC', 'type' => 'earning', 'is_basic' => true, 'is_pf_wage' => true, 'is_esi_wage' => true, 'is_taxable' => true, 'amount' => $basic]],
            'calendar_days' => 30, 'payable_days' => 30.0, 'overtime_minutes' => 0, 'adjustments' => [], 'advances' => [],
            'policies' => ['esi' => ['employee_rate' => 0.75, 'employer_rate' => 3.25, 'gross_threshold' => 21000, 'round_up' => true], 'tds' => ['standard_deduction' => 75000, 'rebate_threshold' => 700000, 'cess_percent' => 4, 'slabs' => [['upto' => 400000, 'rate' => 0], ['upto' => null, 'rate' => 10]]]],
        ];

        $low = $calculator->calculate($base(20000));
        $this->assertSame(150.0, collect($low['deductions'])->firstWhere('code', 'ESI')['amount']);
        $this->assertSame(650.0, $low['employer'][0]['amount']);
        $this->assertNull(collect($low['deductions'])->firstWhere('code', 'TDS'), 'taxable income under the rebate threshold pays no TDS');
        $this->assertNull(collect($calculator->calculate($base(25000))['deductions'])->firstWhere('code', 'ESI'));
        $this->assertSame([], $calculator->calculate([...$base(20000), 'policies' => []])['deductions'], 'no policy means no statutory deduction');
    }

    public function test_policy_configuration_is_validated_and_the_rule_in_force_for_the_month_is_used(): void
    {
        $this->actingAs($this->payroll, 'sanctum');
        $policy = fn (string $type, string $from, array $config): array => ['company_id' => $this->company->id, 'type' => $type, 'effective_from' => $from, 'config' => $config];
        $this->postJson(self::BASE.'/statutory-policies', $policy('pf', '2026-01-01', ['employee_rate' => 120]))->assertStatus(422)->assertJsonValidationErrors('config');
        $this->postJson(self::BASE.'/statutory-policies', $policy('pt', '2026-01-01', ['slabs' => [['from' => 0, 'to' => null, 'amount' => 100], ['from' => 5, 'to' => 9, 'amount' => 1]]]))->assertStatus(422);
        $this->postJson(self::BASE.'/statutory-policies', $policy('pf', '2026-01-01', ['employee_rate' => 12, 'employer_rate' => 12]))->assertCreated();
        $this->postJson(self::BASE.'/statutory-policies', $policy('pf', '2026-01-01', ['employee_rate' => 12, 'employer_rate' => 12]))->assertStatus(422)->assertJsonValidationErrors('effective_from');
        $this->postJson(self::BASE.'/statutory-policies', $policy('pf', '2026-11-15', ['employee_rate' => 10, 'employer_rate' => 10]))->assertCreated();
        $this->postJson(self::BASE.'/statutory-policies', $policy('pf', '2026-12-15', ['employee_rate' => 5, 'employer_rate' => 5]))->assertCreated();

        $this->structure($this->employee, ['BASIC' => 30000]);
        $this->attend($this->employee);
        $id = $this->runFor('2026-11');
        $this->postJson(self::BASE."/payroll-runs/{$id}/calculate")->assertOk();
        $item = PayrollItem::query()->where('employee_id', $this->employee->id)->first();
        $this->assertSame(30000.0, $item->gross);
        $this->assertEquals(3000.0, collect($item->deductions)->firstWhere('code', 'PF')['amount'], 'the 15 Nov rule applies to November, not the later December rule');
        $this->assertSame('2026-11-15', $item->snapshot['policies']['pf']['effective_from']);
    }

    public function test_salary_revision_keeps_history_and_requires_basic_and_a_later_date(): void
    {
        $this->actingAs($this->payroll, 'sanctum');
        $body = fn (string $from, array $items): array => ['employee_id' => $this->employee->id, 'effective_from' => $from, 'reason' => 'Annual', 'items' => $items];
        $basic = ['component_id' => $this->components['BASIC']->id, 'amount' => 20000];
        $hra = ['component_id' => $this->components['HRA']->id, 'amount' => 8000];

        $this->postJson(self::BASE.'/employee-salaries', $body('2026-01-01', [$hra]))->assertStatus(422)->assertJsonValidationErrors('items');
        $this->postJson(self::BASE.'/employee-salaries', $body('2019-01-01', [$basic]))->assertStatus(422)->assertJsonValidationErrors('effective_from');
        $this->postJson(self::BASE.'/employee-salaries', $body('2026-01-01', [$basic, $hra]))->assertCreated()->assertJsonPath('data.monthly_gross', 28000);
        $this->postJson(self::BASE.'/employee-salaries', $body('2026-01-01', [$basic]))->assertStatus(422)->assertJsonValidationErrors('effective_from');
        $this->postJson(self::BASE.'/employee-salaries', $body('2026-07-01', [[...$basic, 'amount' => 25000], $hra]))->assertCreated()->assertJsonPath('data.monthly_gross', 33000);
        $this->getJson(self::BASE."/employee-salaries?employee_id={$this->employee->id}")->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.effective_from', '2026-07-01');
        $this->getJson(self::BASE.'/employee-salaries?current=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.monthly_gross', 33000);
        $this->assertSame(2, EmployeeSalary::query()->count());
    }

    public function test_a_mid_month_revision_is_blended_by_days(): void
    {
        $this->structure($this->employee, ['BASIC' => 30000], '2026-01-01');
        $this->structure($this->employee, ['BASIC' => 60000], '2026-11-16');
        $this->attend($this->employee);
        $this->actingAs($this->payroll, 'sanctum');
        $id = $this->runFor('2026-11');
        $this->postJson(self::BASE."/payroll-runs/{$id}/calculate")->assertOk();

        $this->assertSame(45000.0, PayrollItem::query()->where('employee_id', $this->employee->id)->value('gross'), '15 days at 30000 and 15 days at 60000');
    }

    public function test_full_payroll_workflow_with_lop_locking_payslips_and_audit(): void
    {
        $this->policy('pf', ['employee_rate' => 12, 'employer_rate' => 12, 'wage_ceiling' => 15000]);
        $this->policy('pt', ['slabs' => [['from' => 0, 'to' => 14999, 'amount' => 0], ['from' => 15000, 'to' => null, 'amount' => 200]]]);
        $this->structure($this->employee, ['BASIC' => 20000, 'HRA' => 10000, 'SPL' => 10000]);
        $this->attend($this->employee, ['2026-11-10', '2026-11-11']);
        $this->structure($this->other, ['BASIC' => 10000]);
        $this->attend($this->other);

        $this->actingAs($this->payroll, 'sanctum');
        $this->postJson(self::BASE.'/payroll-runs', ['company_id' => $this->company->id, 'period' => '2026-12'])->assertStatus(422)->assertJsonValidationErrors('period');
        $id = $this->postJson(self::BASE.'/payroll-runs', ['company_id' => $this->company->id, 'period' => '2026-11'])->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
        $this->postJson(self::BASE.'/payroll-runs', ['company_id' => $this->company->id, 'period' => '2026-11'])->assertStatus(422)->assertJsonValidationErrors('period');
        $this->postJson(self::BASE."/payroll-runs/{$id}/validate")->assertStatus(422);

        $this->postJson(self::BASE."/payroll-runs/{$id}/calculate")->assertOk()->assertJsonPath('data.status', 'calculated')->assertJsonPath('data.employee_count', 2);
        $row = $this->getJson(self::BASE."/payroll-runs/{$id}/items?search=EMP-E")->assertOk()->json('data.0');
        $this->assertSame(28, (int) $row['payable_days']);
        $this->assertSame(2, (int) $row['lop_days']);
        $this->assertSame(37333.33, $row['gross']);
        $this->assertSame(35333.33, $row['net']);
        $this->postJson(self::BASE."/payroll-runs/{$id}/calculate")->assertOk();
        $this->assertSame(2, PayrollItem::query()->count(), 'recalculation never duplicates an employee');

        $this->postJson(self::BASE."/payroll-runs/{$id}/validate")->assertOk()->assertJsonPath('data.status', 'validated');
        $this->postJson(self::BASE."/payroll-runs/{$id}/approve")->assertForbidden();
        $this->postJson(self::BASE."/payroll-runs/{$id}/review")->assertOk()->assertJsonPath('data.status', 'hr_review');
        $this->postJson(self::BASE."/payroll-runs/{$id}/calculate")->assertStatus(422);

        $this->actingAs($this->approver, 'sanctum')->postJson(self::BASE."/payroll-runs/{$id}/process")->assertForbidden();
        $this->postJson(self::BASE."/payroll-runs/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->actingAs($this->payroll, 'sanctum')->postJson(self::BASE."/payroll-runs/{$id}/calculate")->assertStatus(422);
        $this->postJson(self::BASE.'/payroll-adjustments', ['employee_id' => $this->employee->id, 'period' => '2026-11', 'type' => 'bonus', 'amount' => 500, 'description' => 'Late'])->assertStatus(422)->assertJsonValidationErrors('period');
        $this->deleteJson(self::BASE."/payroll-runs/{$id}")->assertStatus(422);

        $this->postJson(self::BASE."/payroll-runs/{$id}/lock")->assertStatus(422);
        $this->postJson(self::BASE."/payroll-runs/{$id}/process")->assertOk()->assertJsonPath('data.status', 'processed');
        $this->postJson(self::BASE."/payroll-runs/{$id}/process")->assertStatus(422);
        $this->assertSame(2, Payslip::query()->count());
        $this->postJson(self::BASE."/payroll-runs/{$id}/lock")->assertOk()->assertJsonPath('data.status', 'locked');
        $this->postJson(self::BASE."/payroll-runs/{$id}/calculate")->assertStatus(422);

        foreach (['created', 'calculated', 'validated', 'review', 'approved', 'processed', 'locked'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => "hrms.payroll.{$action}"]);
        }
    }

    public function test_validation_blocks_negative_net_and_manual_corrections_need_a_reason_and_are_audited(): void
    {
        $this->structure($this->employee, ['BASIC' => 20000]);
        $this->attend($this->employee);
        $this->actingAs($this->payroll, 'sanctum');
        $id = $this->runFor('2026-11');
        $this->postJson(self::BASE."/payroll-runs/{$id}/calculate")->assertOk();
        $item = PayrollItem::query()->first();

        $this->patchJson(self::BASE."/payroll-items/{$item->id}/adjust", ['amount' => -500])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->patchJson(self::BASE."/payroll-items/{$item->id}/adjust", ['amount' => -99999, 'reason' => 'Too much'])->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->patchJson(self::BASE."/payroll-items/{$item->id}/adjust", ['amount' => -500, 'reason' => 'Recover overpayment'])->assertOk()->assertJsonPath('data.net', 19500)->assertJsonPath('data.manual_adjustment', -500);
        $this->patchJson(self::BASE."/payroll-items/{$item->id}/adjust", ['amount' => -200, 'reason' => 'Revised'])->assertOk()->assertJsonPath('data.net', 19800);
        $this->assertSame(19800.0, (float) PayrollRun::query()->first()->total_net);
        $this->assertDatabaseHas('audit_logs', ['action' => 'hrms.payroll.item-adjusted']);

        $item->update(['net' => -10]);
        $this->postJson(self::BASE."/payroll-runs/{$id}/validate")->assertStatus(422)->assertJsonValidationErrors('status');
        $this->assertSame('calculated', PayrollRun::query()->first()->status);
    }

    public function test_bonus_deduction_and_advance_flow_through_payroll_and_the_advance_is_recovered_once(): void
    {
        $this->structure($this->employee, ['BASIC' => 20000]);
        $this->attend($this->employee);
        $this->actingAs($this->payroll, 'sanctum');
        $this->postJson(self::BASE.'/payroll-adjustments', ['employee_id' => $this->employee->id, 'period' => '2026-11', 'type' => 'bonus', 'amount' => 3000, 'description' => 'Festival bonus'])->assertCreated();
        $this->postJson(self::BASE.'/payroll-adjustments', ['employee_id' => $this->employee->id, 'period' => '2026-11', 'type' => 'deduction', 'amount' => 400, 'description' => 'Uniform'])->assertCreated();
        $this->postJson(self::BASE.'/payroll-adjustments', ['employee_id' => $this->employee->id, 'period' => '2026-11', 'type' => 'bonus', 'amount' => 0, 'description' => 'x'])->assertStatus(422);
        $this->postJson(self::BASE.'/salary-advances', ['employee_id' => $this->employee->id, 'amount' => 3000, 'monthly_installment' => 2000, 'recovery_from' => '2026-11-01', 'reason' => 'Medical'])->assertCreated()->assertJsonPath('data.balance', 3000);
        $this->postJson(self::BASE.'/salary-advances', ['employee_id' => $this->employee->id, 'amount' => 100, 'monthly_installment' => 100, 'recovery_from' => '2026-11-01'])->assertStatus(422);

        $id = $this->runFor('2026-11');
        $this->postJson(self::BASE."/payroll-runs/{$id}/calculate")->assertOk();
        $item = PayrollItem::query()->first();
        $this->assertSame(23000.0, $item->gross);
        $this->assertSame(20600.0, $item->net);
        $this->postJson(self::BASE."/payroll-runs/{$id}/validate")->assertOk();
        $this->postJson(self::BASE."/payroll-runs/{$id}/review")->assertOk();
        $this->actingAs($this->approver, 'sanctum')->postJson(self::BASE."/payroll-runs/{$id}/approve")->assertOk();
        $this->actingAs($this->payroll, 'sanctum')->postJson(self::BASE."/payroll-runs/{$id}/process")->assertOk();

        $advance = SalaryAdvance::query()->first();
        $this->assertSame(2000.0, (float) $advance->recovered);
        $this->assertSame('active', $advance->status);
        $this->assertSame(2, PayrollAdjustment::query()->whereNotNull('payroll_item_id')->count());
        $this->deleteJson(self::BASE.'/payroll-adjustments/'.PayrollAdjustment::query()->first()->id)->assertStatus(422);
    }

    public function test_unpaid_leave_is_loss_of_pay(): void
    {
        $unpaid = LeaveType::query()->create(['company_id' => $this->company->id, 'name' => 'Leave Without Pay', 'code' => 'LWP', 'is_paid' => false]);
        $this->structure($this->employee, ['BASIC' => 30000]);
        $this->attend($this->employee, ['2026-11-16', '2026-11-17', '2026-11-18']);
        LeaveApplication::query()->create(['employee_id' => $this->employee->id, 'leave_type_id' => $unpaid->id, 'from_date' => '2026-11-16', 'to_date' => '2026-11-17', 'days' => 2, 'reason' => 'Personal', 'status' => 'approved', 'levels' => ['manager'], 'current_level' => 1]);
        $this->actingAs($this->payroll, 'sanctum');
        $id = $this->runFor('2026-11');
        $this->postJson(self::BASE."/payroll-runs/{$id}/calculate")->assertOk();

        $item = PayrollItem::query()->first();
        $this->assertSame(3.0, $item->lop_days, '2 unpaid leave days and 1 absent day');
        $this->assertSame(27000.0, $item->gross);
    }

    public function test_employees_without_a_salary_are_excluded_with_a_warning(): void
    {
        $this->structure($this->employee, ['BASIC' => 30000]);
        $this->attend($this->employee);
        $this->actingAs($this->payroll, 'sanctum');
        $id = $this->runFor('2026-11');
        $this->postJson(self::BASE."/payroll-runs/{$id}/calculate")->assertOk()->assertJsonPath('data.employee_count', 1);
        $this->postJson(self::BASE."/payroll-runs/{$id}/validate")->assertOk();
        $this->assertTrue(collect(PayrollRun::query()->first()->validation['warnings'])->contains(fn (string $warning): bool => str_contains($warning, 'EMP-O')));
    }

    public function test_payslips_are_private_downloadable_and_bank_statement_follows_approval(): void
    {
        $this->structure($this->employee, ['BASIC' => 30000]);
        $this->structure($this->other, ['BASIC' => 20000]);
        $this->attend($this->employee);
        $this->attend($this->other);
        EmployeeBankDetail::query()->create(['employee_id' => $this->employee->id, 'bank_name' => 'HDFC', 'account_holder_name' => 'Ravi Mehta', 'account_number' => '1234567890', 'ifsc_code' => 'HDFC0000001']);
        $this->actingAs($this->payroll, 'sanctum');
        $id = $this->runFor('2026-11');
        $this->postJson(self::BASE."/payroll-runs/{$id}/calculate")->assertOk();
        $this->get(self::BASE."/payroll-runs/{$id}/bank-statement")->assertStatus(422);
        $this->postJson(self::BASE."/payroll-runs/{$id}/validate")->assertOk();
        $this->postJson(self::BASE."/payroll-runs/{$id}/review")->assertOk();
        $this->actingAs($this->approver, 'sanctum')->postJson(self::BASE."/payroll-runs/{$id}/approve")->assertOk();
        $this->actingAs($this->approver, 'sanctum')->get(self::BASE."/payroll-runs/{$id}/bank-statement")->assertForbidden();
        $this->actingAs($this->payroll, 'sanctum');
        $csv = $this->get(self::BASE."/payroll-runs/{$id}/bank-statement")->assertOk()->streamedContent();
        $this->assertStringContainsString('1234567890', $csv);
        $this->assertStringContainsString('30000.00', $csv);
        $this->postJson(self::BASE."/payroll-runs/{$id}/process")->assertOk();

        $mine = $this->actingAs($this->employeeUser, 'sanctum')->getJson(self::BASE.'/payslips')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.net', 30000)->json('data.0');
        $pdf = $this->get(self::BASE."/payslips/{$mine['id']}/download")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('Content-Type'));

        $theirs = Payslip::query()->where('employee_id', $this->other->id)->value('id');
        $this->get(self::BASE."/payslips/{$theirs}/download")->assertForbidden();
        $this->getJson(self::BASE.'/payslips?employee_id='.$this->other->id)->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->payroll, 'sanctum')->getJson(self::BASE.'/payslips')->assertOk()->assertJsonCount(2, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'hrms.payslip.downloaded']);
    }

    public function test_payroll_and_salary_data_need_permission_and_company_scope(): void
    {
        $this->actingAs($this->employeeUser, 'sanctum');
        $this->getJson(self::BASE.'/payroll-runs')->assertForbidden();
        $this->getJson(self::BASE.'/employee-salaries')->assertForbidden();
        $this->getJson(self::BASE.'/salary-components')->assertForbidden();
        $this->postJson(self::BASE.'/payroll-runs', ['company_id' => $this->company->id, 'period' => '2026-11'])->assertForbidden();

        $other = Company::query()->create(['name' => 'Company B', 'code' => 'BCO']);
        $user = $this->userWith(['hrms.payroll.view', 'hrms.payroll.create'], false);
        UserScope::query()->create(['user_id' => $user->id, 'company_id' => $other->id]);
        $this->actingAs($user, 'sanctum')->postJson(self::BASE.'/payroll-runs', ['company_id' => $this->company->id, 'period' => '2026-11'])->assertStatus(403);
        $this->actingAs($this->payroll, 'sanctum');
        $id = $this->runFor('2026-11');
        $this->actingAs($user, 'sanctum')->getJson(self::BASE.'/payroll-runs')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::BASE."/payroll-runs/{$id}")->assertForbidden();
    }

    public function test_components_cannot_be_duplicated_or_deleted_once_used(): void
    {
        $this->actingAs($this->payroll, 'sanctum');
        $this->postJson(self::BASE.'/salary-components', ['company_id' => $this->company->id, 'name' => 'Dup', 'code' => 'BASIC', 'type' => 'earning'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson(self::BASE.'/salary-components', ['company_id' => $this->company->id, 'name' => 'Bad basic', 'code' => 'BB', 'type' => 'deduction', 'is_basic' => true])->assertStatus(422);
        $this->structure($this->employee, ['BASIC' => 20000]);
        $this->deleteJson(self::BASE.'/salary-components/'.$this->components['BASIC']->id)->assertStatus(422);
        $this->putJson(self::BASE.'/salary-components/'.$this->components['BASIC']->id, ['type' => 'deduction'])->assertStatus(422);
        $this->deleteJson(self::BASE.'/salary-components/'.$this->components['SPL']->id)->assertOk();
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function policy(string $type, array $config, string $from = '2026-01-01'): void
    {
        StatutoryPolicy::query()->create(['company_id' => $this->company->id, 'type' => $type, 'effective_from' => $from, 'config' => $config]);
    }

    /**
     * @param  array<string, float|int>  $amounts
     */
    private function structure(Employee $employee, array $amounts, string $from = '2026-01-01'): void
    {
        $salary = EmployeeSalary::query()->create(['employee_id' => $employee->id, 'effective_from' => $from, 'monthly_gross' => array_sum($amounts)]);

        foreach ($amounts as $code => $amount) {
            $salary->items()->create(['component_id' => $this->components[$code]->id, 'amount' => $amount]);
        }
    }

    /**
     * @param  list<string>  $absent
     */
    private function attend(Employee $employee, array $absent = []): void
    {
        for ($day = Carbon::parse('2026-11-01'); $day->month === 11; $day->addDay()) {
            if ($day->dayOfWeek === 0 || in_array($day->toDateString(), $absent, true)) {
                continue;
            }

            Attendance::query()->create(['employee_id' => $employee->id, 'attendance_date' => $day->toDateString(), 'shift_id' => $this->shift->id, 'check_in_at' => $day->copy()->setTime(9, 0), 'check_out_at' => $day->copy()->setTime(18, 0), 'status' => 'present', 'approval_status' => 'approved', 'source' => 'web']);
        }
    }

    private function runFor(string $period): int
    {
        return $this->postJson(self::BASE.'/payroll-runs', ['company_id' => $this->company->id, 'period' => $period])->assertCreated()->json('data.id');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function employee(array $overrides = []): Employee
    {
        return Employee::query()->create(array_merge([
            'employee_code' => 'EMP-'.random_int(10000, 99999), 'first_name' => 'Ravi', 'last_name' => 'Mehta', 'gender' => 'male', 'date_of_birth' => '1985-01-01', 'mobile' => '9000000001',
            'company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'department_id' => $this->department->id, 'designation_id' => $this->designation->id,
            'employment_type' => 'full_time', 'joining_date' => '2020-01-01', 'status' => 'active',
        ], $overrides));
    }

    /**
     * @param  list<string>  $codes
     */
    private function linkedUser(Employee $employee, array $codes): User
    {
        $user = $this->userWith($codes, false);
        $employee->update(['user_id' => $user->id]);

        return $user;
    }

    /**
     * @param  list<string>  $codes
     */
    private function userWith(array $codes, bool $allCompanies = true): User
    {
        $user = User::factory()->create();

        if ($allCompanies) {
            UserScope::query()->create(['user_id' => $user->id, 'company_id' => null]);
        }

        foreach ($codes as $code) {
            $user->permissions()->attach(Permission::query()->where('code', $code)->firstOrFail(), ['is_granted' => true]);
        }

        return $user;
    }
}
