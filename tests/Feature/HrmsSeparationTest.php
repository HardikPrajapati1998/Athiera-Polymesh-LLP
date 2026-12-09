<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeSalary;
use App\Modules\HRMS\Models\EmploymentHistory;
use App\Modules\HRMS\Models\SalaryAdvance;
use App\Modules\HRMS\Models\UserScope;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HrmsSeparationTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/hrms/separations';

    private Company $company;

    private Branch $branch;

    private Department $department;

    private Designation $designation;

    private Employee $manager;

    private Employee $employee;

    private Employee $peer;

    private User $managerUser;

    private User $employeeUser;

    private User $peerUser;

    private User $hr;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
        Carbon::setTestNow('2026-12-09 09:00:00');
        $this->company = Company::query()->create(['name' => 'Company A', 'code' => 'ALP']);
        $this->branch = Branch::query()->create(['company_id' => $this->company->id, 'name' => 'HQ', 'code' => 'HQ']);
        $this->department = Department::query()->create(['company_id' => $this->company->id, 'name' => 'Finance', 'code' => 'FIN']);
        $this->designation = Designation::query()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id, 'name' => 'Accountant']);
        $this->manager = $this->employee(['employee_code' => 'EMP-M', 'mobile' => '9000000010']);
        $this->employee = $this->employee(['employee_code' => 'EMP-E', 'mobile' => '9000000011', 'reporting_manager_id' => $this->manager->id, 'joining_date' => '2024-03-01']);
        $this->peer = $this->employee(['employee_code' => 'EMP-P', 'mobile' => '9000000012']);
        $this->managerUser = $this->linkedUser($this->manager, ['hrms.separation.view', 'hrms.separation.create', 'hrms.separation.approve', 'hrms.separation.reject']);
        $this->employeeUser = $this->linkedUser($this->employee, ['hrms.separation.view', 'hrms.separation.create']);
        $this->peerUser = $this->linkedUser($this->peer, ['hrms.separation.view', 'hrms.separation.create']);
        $this->hr = $this->userWith(['hrms.separation.view', 'hrms.separation.update', 'hrms.separation.clear', 'hrms.separation.approve', 'hrms.separation.reject']);
        $this->finance = $this->userWith(['hrms.separation.view', 'hrms.separation.settle', 'hrms.separation.clear']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_resignation_approval_rejection_and_withdrawal(): void
    {
        $this->actingAs($this->employeeUser, 'sanctum');
        $this->postJson(self::BASE, ['reason' => 'Relocating', 'requested_last_day' => '2026-12-01'])->assertStatus(422)->assertJsonValidationErrors('requested_last_day');
        $this->postJson(self::BASE, ['type' => 'termination', 'reason' => 'x', 'requested_last_day' => '2027-01-08'])->assertStatus(422)->assertJsonValidationErrors('type');
        $this->postJson(self::BASE, ['employee_id' => $this->peer->id, 'reason' => 'x', 'requested_last_day' => '2027-01-08'])->assertForbidden();
        $id = $this->postJson(self::BASE, ['reason' => 'Relocating', 'requested_last_day' => '2026-12-20'])->assertCreated()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.notice_shortfall_days', 19)->json('data.id');
        $this->postJson(self::BASE, ['reason' => 'Again', 'requested_last_day' => '2027-01-08'])->assertStatus(422);

        $this->postJson(self::BASE."/{$id}/approve")->assertForbidden();
        $this->actingAs($this->peerUser, 'sanctum')->getJson(self::BASE.'/'.$id)->assertForbidden();
        $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE."/{$id}/reject")->assertStatus(422)->assertJsonValidationErrors('note');
        $this->postJson(self::BASE."/{$id}/approve", ['approved_last_day' => '2026-12-05'])->assertStatus(422);
        $this->postJson(self::BASE."/{$id}/approve", ['approved_last_day' => '2026-12-20', 'note' => 'Notice waived'])->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonCount(5, 'data.clearances')->assertJsonPath('data.days_remaining', 11);
        $this->assertSame('on_notice', $this->employee->fresh()->status);
        $this->postJson(self::BASE."/{$id}/approve")->assertStatus(422);

        $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE."/{$id}/withdraw")->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->assertSame('active', $this->employee->fresh()->status);
        $this->postJson(self::BASE."/{$id}/withdraw")->assertStatus(422);

        $second = $this->postJson(self::BASE, ['reason' => 'Better offer', 'requested_last_day' => '2027-01-08'])->assertCreated()->json('data.id');
        $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE."/{$second}/reject", ['note' => 'Please discuss'])->assertOk()->assertJsonPath('data.status', 'rejected');

        $own = $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE, ['reason' => 'Retiring', 'requested_last_day' => '2027-01-08'])->assertCreated()->json('data.id');
        $this->postJson(self::BASE."/{$own}/approve")->assertForbidden();
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE, ['employee_id' => $this->peer->id, 'type' => 'termination', 'reason' => 'Misconduct', 'requested_last_day' => '2026-12-12'])->assertCreated()->assertJsonPath('data.type', 'termination');
    }

    public function test_clearance_assets_settlement_completion_and_letters(): void
    {
        EmployeeSalary::query()->create(['employee_id' => $this->employee->id, 'effective_from' => '2024-03-01', 'monthly_gross' => 31000]);
        SalaryAdvance::query()->create(['employee_id' => $this->employee->id, 'amount' => 5000, 'monthly_installment' => 1000, 'recovered' => 1000, 'recovery_from' => '2026-12-01', 'reason' => 'Advance', 'status' => 'active']);
        $id = $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE, ['reason' => 'Higher studies', 'requested_last_day' => '2026-12-20'])->assertCreated()->json('data.id');
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE."/{$id}/approve")->assertOk();

        $this->postJson(self::BASE."/{$id}/assets", ['name' => 'Laptop', 'asset_tag' => 'LT-1'])->assertOk()->assertJsonCount(1, 'data.assets');
        $asset = $this->getJson(self::BASE."/{$id}")->json('data.assets.0.id');
        $this->postJson(self::BASE."/{$id}/clear", ['department' => 'admin'])->assertStatus(422);
        $this->putJson(self::BASE."/{$id}/assets/{$asset}", ['status' => 'returned'])->assertStatus(422)->assertJsonValidationErrors('returned_on');
        $this->putJson(self::BASE."/{$id}/assets/{$asset}", ['status' => 'returned', 'returned_on' => '2026-12-09'])->assertOk();
        foreach (['admin', 'department', 'it', 'hr'] as $department) {
            $this->postJson(self::BASE."/{$id}/clear", ['department' => $department])->assertOk();
        }
        $this->postJson(self::BASE."/{$id}/clear", ['department' => 'hr'])->assertStatus(422);
        $this->postJson(self::BASE."/{$id}/clear", ['department' => 'finance'])->assertStatus(422);
        $this->postJson(self::BASE."/{$id}/complete")->assertStatus(422);

        $this->postJson(self::BASE."/{$id}/calculate")->assertOk()->assertJsonCount(2, 'data.settlement_items');
        $this->postJson(self::BASE."/{$id}/calculate")->assertOk()->assertJsonCount(2, 'data.settlement_items');
        $this->postJson(self::BASE."/{$id}/settlement-items", ['kind' => 'earning', 'label' => 'Leave encashment', 'amount' => 1500])->assertOk()->assertJsonCount(3, 'data.settlement_items');
        $this->postJson(self::BASE."/{$id}/approve-settlement")->assertForbidden();
        $this->actingAs($this->finance, 'sanctum')->postJson(self::BASE."/{$id}/approve-settlement")->assertOk()->assertJsonPath('data.settlement_status', 'approved')->assertJsonPath('data.settlement_net', '17500.00');
        $this->postJson(self::BASE."/{$id}/settlement-items", ['kind' => 'earning', 'label' => 'Late', 'amount' => 1])->assertForbidden();

        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE."/{$id}/exit-interview", ['conducted_on' => '2026-12-09', 'primary_reason' => 'Studies', 'would_rehire' => true, 'feedback' => 'Good team'])->assertOk();
        $this->postJson(self::BASE."/{$id}/complete")->assertStatus(422)->assertJsonPath('errors.status.0', 'The employee is serving notice until 2026-12-20.');
        $this->actingAs($this->managerUser, 'sanctum')->getJson(self::BASE."/{$id}")->assertOk()->assertJsonPath('data.settlement_items', null)->assertJsonPath('data.exit_interview', null);
        $this->actingAs($this->employeeUser, 'sanctum')->getJson(self::BASE."/{$id}")->assertOk()->assertJsonPath('data.exit_interview', null)->assertJsonCount(3, 'data.settlement_items');
        $this->actingAs($this->hr, 'sanctum')->getJson(self::BASE."/{$id}")->assertJsonPath('data.exit_interview.primary_reason', 'Studies');

        Carbon::setTestNow('2026-12-21 10:00:00');
        $this->postJson(self::BASE."/{$id}/letters/relieving")->assertStatus(405);
        $this->getJson(self::BASE."/{$id}/letters/relieving")->assertStatus(422);
        $this->postJson(self::BASE."/{$id}/complete")->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.relieving_letter_no', 'RL-00001');
        $this->assertSame('separated', $this->employee->fresh()->status);
        $this->assertFalse($this->employeeUser->fresh()->is_active);
        $this->assertSame('closed', SalaryAdvance::query()->first()->status);
        $this->assertTrue(EmploymentHistory::query()->where('employee_id', $this->employee->id)->where('change_type', 'separated')->exists());
        $this->postJson(self::BASE."/{$id}/complete")->assertStatus(422);

        $this->get(self::BASE."/{$id}/letters/relieving")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(self::BASE."/{$id}/letters/experience")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(self::BASE."/{$id}/letters/offer")->assertNotFound();
        $this->actingAs($this->peerUser, 'sanctum')->get(self::BASE."/{$id}/letters/relieving")->assertForbidden();
    }

    public function test_settlement_salary_is_prorated_to_the_last_working_day(): void
    {
        EmployeeSalary::query()->create(['employee_id' => $this->employee->id, 'effective_from' => '2024-03-01', 'monthly_gross' => 31000]);
        $id = $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE, ['reason' => 'Move', 'requested_last_day' => '2026-12-20'])->json('data.id');
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE."/{$id}/approve")->assertOk();
        $this->postJson(self::BASE."/{$id}/calculate")->assertOk()->assertJsonPath('data.settlement_items.0.amount', '20000.00')->assertJsonPath('data.settlement_items.0.label', 'Salary for 20 day(s) of Dec 2026');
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
