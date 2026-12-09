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
use App\Modules\HRMS\Models\LeaveApplication;
use App\Modules\HRMS\Models\LeaveTransaction;
use App\Modules\HRMS\Models\LeaveType;
use App\Modules\HRMS\Models\Separation;
use App\Modules\HRMS\Models\UserScope;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HrmsDashboardReportsTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/hrms';

    private Company $company;

    private Branch $branch;

    private Department $finance;

    private Department $sales;

    private Designation $designation;

    private Employee $manager;

    private Employee $member;

    private Employee $outsider;

    private User $managerUser;

    private User $memberUser;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
        Carbon::setTestNow('2026-12-09 09:00:00');
        $this->company = Company::query()->create(['name' => 'Company A', 'code' => 'ALP']);
        $this->branch = Branch::query()->create(['company_id' => $this->company->id, 'name' => 'HQ', 'code' => 'HQ']);
        $this->finance = Department::query()->create(['company_id' => $this->company->id, 'name' => 'Finance', 'code' => 'FIN']);
        $this->sales = Department::query()->create(['company_id' => $this->company->id, 'name' => 'Sales', 'code' => 'SAL']);
        $this->designation = Designation::query()->create(['company_id' => $this->company->id, 'department_id' => $this->finance->id, 'name' => 'Accountant']);
        $this->manager = $this->employee(['employee_code' => 'EMP-M', 'mobile' => '9000000010', 'date_of_birth' => '1980-12-14']);
        $this->member = $this->employee(['employee_code' => 'EMP-E', 'mobile' => '9000000011', 'reporting_manager_id' => $this->manager->id, 'joining_date' => '2026-11-29', 'date_of_birth' => '1990-05-05']);
        $this->outsider = $this->employee(['employee_code' => 'EMP-O', 'mobile' => '9000000012', 'department_id' => $this->sales->id, 'joining_date' => '2023-12-19']);
        $this->employee(['employee_code' => 'EMP-X', 'mobile' => '9000000013', 'status' => 'inactive', 'department_id' => $this->sales->id]);
        $this->managerUser = $this->linkedUser($this->manager, ['hrms.dashboard.view', 'hrms.employees.view', 'hrms.reports.view']);
        $this->memberUser = $this->linkedUser($this->member, ['hrms.dashboard.view']);
        $this->hr = $this->userWith(['hrms.dashboard.view', 'hrms.employees.view', 'hrms.reports.view', 'hrms.reports.export', 'hrms.leave-applications.view', 'hrms.leave-applications.approve', 'hrms.expenses.approve']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dashboard_figures_come_from_records_and_respect_scope(): void
    {
        $type = LeaveType::query()->create(['company_id' => $this->company->id, 'name' => 'Casual', 'code' => 'CL', 'is_paid' => true, 'days_per_year' => 12, 'accrual_type' => 'yearly']);
        LeaveApplication::query()->create(['employee_id' => $this->outsider->id, 'leave_type_id' => $type->id, 'from_date' => '2026-12-08', 'to_date' => '2026-12-10', 'days' => 3, 'reason' => 'Trip', 'status' => 'approved', 'levels' => [], 'current_level' => 0]);
        LeaveApplication::query()->create(['employee_id' => $this->member->id, 'leave_type_id' => $type->id, 'from_date' => '2026-12-20', 'to_date' => '2026-12-21', 'days' => 2, 'reason' => 'Trip', 'status' => 'pending', 'levels' => [], 'current_level' => 0]);
        Attendance::query()->create(['employee_id' => $this->manager->id, 'attendance_date' => '2026-12-09', 'status' => 'present', 'approval_status' => 'approved', 'check_in_at' => '2026-12-09 09:00:00']);

        $data = $this->actingAs($this->hr, 'sanctum')->getJson(self::BASE.'/dashboard')->assertOk()->json('data.organization');
        $this->assertSame(4, $data['cards']['total_employees']);
        $this->assertSame(3, $data['cards']['active_employees']);
        $this->assertSame(1, $data['cards']['inactive_employees']);
        $this->assertSame(1, $data['cards']['new_joinings']);
        $this->assertSame(1, $data['cards']['on_leave']);
        $this->assertSame(1, $data['cards']['present_today']);
        $this->assertSame(1, $data['cards']['pending_leave_requests']);
        $this->assertSame(1, $data['cards']['pending_approvals']);
        $this->assertSame(['leave', 'expenses'], array_column($data['approvals'], 'key'));
        $this->assertSame('EMP-M', $data['birthdays'][0]['employee_code']);
        $this->assertSame(5, $data['birthdays'][0]['in_days']);
        $this->assertSame(3, $data['anniversaries'][0]['years']);
        $this->assertCount(12, $data['headcount_trend']);
        $this->assertSame(4, end($data['headcount_trend'])['count']);
        $this->assertSame(['Finance' => 2, 'Sales' => 1], collect($data['departments'])->pluck('count', 'name')->all());
        $this->assertSame(1, $data['attendance_summary']['present']);
        $this->assertSame(3.0, (float) $data['leave_statistics']['by_type'][0]['days']);

        $team = $this->actingAs($this->managerUser, 'sanctum')->getJson(self::BASE.'/dashboard')->assertOk()->json('data.organization');
        $this->assertSame(2, $team['cards']['total_employees']);
        $this->assertNull($team['cards']['pending_leave_requests']);
        $this->assertSame([], $team['approvals']);
        $this->assertSame([], $team['recent_activities']);

        $this->actingAs($this->memberUser, 'sanctum')->getJson(self::BASE.'/dashboard')->assertOk()->assertJsonPath('data.organization', null)->assertJsonPath('data.me.employee.employee_code', 'EMP-E')->assertJsonPath('data.me.pending_leave', 1);
        $this->actingAs($this->userWith([]), 'sanctum')->getJson(self::BASE.'/dashboard')->assertForbidden();
    }

    public function test_reports_are_filtered_by_permission_and_scope(): void
    {
        $this->actingAs($this->memberUser, 'sanctum')->getJson(self::BASE.'/reports')->assertForbidden();
        $keys = $this->actingAs($this->managerUser, 'sanctum')->getJson(self::BASE.'/reports')->assertOk()->json('data.*.key');
        $this->assertSame(['employee-master', 'headcount', 'joiners-leavers'], $keys);
        $this->getJson(self::BASE.'/reports/payroll-register')->assertForbidden();
        $this->getJson(self::BASE.'/reports/nonsense')->assertNotFound();
        $this->getJson(self::BASE.'/reports/employee-master/export')->assertForbidden();

        $this->getJson(self::BASE.'/reports/employee-master')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.summary.employees', 2);
        $rows = $this->actingAs($this->hr, 'sanctum')->getJson(self::BASE.'/reports/employee-master')->assertOk()->assertJsonPath('meta.total', 4)->json('data.rows');
        $this->assertContains('EMP-O', array_column($rows, 'employee_code'));
        $this->getJson(self::BASE.'/reports/employee-master?department_id='.$this->sales->id.'&status=active')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson(self::BASE.'/reports/employee-master?per_page=2&page=2')->assertOk()->assertJsonCount(2, 'data.rows')->assertJsonPath('meta.last_page', 2);

        $head = $this->getJson(self::BASE.'/reports/headcount')->assertOk()->json('data');
        $this->assertSame(4, $head['summary']['total']);
        $this->assertSame(['Finance' => 2, 'Sales' => 2], collect($head['rows'])->pluck('total', 'group')->all());
        $this->getJson(self::BASE.'/reports/headcount?group_by=bogus')->assertStatus(422);
    }

    public function test_joiners_leavers_attendance_leave_and_export(): void
    {
        $this->outsider->update(['status' => 'separated']);
        Separation::query()->create(['employee_id' => $this->outsider->id, 'type' => 'resignation', 'reason' => 'Move', 'submitted_on' => '2026-11-01', 'notice_days' => 30, 'requested_last_day' => '2026-12-01', 'approved_last_day' => '2026-12-01', 'status' => 'completed']);
        $this->actingAs($this->hr, 'sanctum');
        $data = $this->getJson(self::BASE.'/reports/joiners-leavers?from=2026-11-01&to=2026-12-09')->assertOk()->json('data');
        $this->assertSame(1, $data['summary']['joiners']);
        $this->assertSame(1, $data['summary']['leavers']);
        $this->assertGreaterThan(0, $data['summary']['attrition_rate_percent']);
        $this->assertSame(['Joined', 'Left'], array_column($data['rows'], 'event'));
        $this->getJson(self::BASE.'/reports/joiners-leavers?from=2026-12-09&to=2026-11-01')->assertStatus(422);

        $type = LeaveType::query()->create(['company_id' => $this->company->id, 'name' => 'Casual', 'code' => 'CL', 'is_paid' => true, 'days_per_year' => 12, 'accrual_type' => 'yearly']);
        LeaveTransaction::query()->create(['employee_id' => $this->member->id, 'leave_type_id' => $type->id, 'year' => 2026, 'type' => 'allocation', 'days' => 12]);
        $this->actingAs($this->userWith(['hrms.reports.view', 'hrms.leave-balances.view', 'hrms.attendance.view']), 'sanctum');
        $leave = $this->getJson(self::BASE.'/reports/leave-balance?year=2026')->assertOk()->json('data.rows');
        $this->assertSame(12.0, (float) $leave[0]['balance']);
        $this->getJson(self::BASE.'/reports/attendance-summary?month=2026-12')->assertOk()->assertJsonPath('data.summary.month', '2026-12');
        $this->getJson(self::BASE.'/reports/attendance-summary?month=12-2026')->assertStatus(422);

        $csv = $this->actingAs($this->hr, 'sanctum')->get(self::BASE.'/reports/employee-master/export?format=csv');
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('EMP-M', $csv->streamedContent());
        $this->getJson(self::BASE.'/reports/employee-master/export?format=pdf')->assertStatus(422);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function employee(array $overrides = []): Employee
    {
        return Employee::query()->create(array_merge([
            'employee_code' => 'EMP-'.random_int(10000, 99999), 'first_name' => 'Ravi', 'last_name' => 'Mehta', 'gender' => 'male', 'date_of_birth' => '1985-01-01', 'mobile' => '9000000001',
            'company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'department_id' => $this->finance->id, 'designation_id' => $this->designation->id,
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
