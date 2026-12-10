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
use App\Modules\HRMS\Models\Holiday;
use App\Modules\HRMS\Models\LeaveApplication;
use App\Modules\HRMS\Models\LeavePolicy;
use App\Modules\HRMS\Models\LeaveTransaction;
use App\Modules\HRMS\Models\LeaveType;
use App\Modules\HRMS\Models\Shift;
use App\Modules\HRMS\Models\UserScope;
use App\Modules\HRMS\Services\LeaveBalanceService;
use App\Modules\HRMS\Services\SettingsService;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HrmsLeaveTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/hrms';

    private Company $company;

    private Branch $branch;

    private Department $department;

    private Designation $designation;

    private LeaveType $casual;

    private Employee $manager;

    private Employee $employee;

    private User $managerUser;

    private User $employeeUser;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
        Carbon::setTestNow('2026-12-09 09:00:00');
        $this->company = Company::query()->create(['name' => 'Company A', 'code' => 'ALP']);
        $this->branch = Branch::query()->create(['company_id' => $this->company->id, 'name' => 'HQ', 'code' => 'HQ']);
        $this->department = Department::query()->create(['company_id' => $this->company->id, 'name' => 'Finance', 'code' => 'FIN']);
        $this->designation = Designation::query()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id, 'name' => 'Accountant']);
        Shift::query()->create(['company_id' => $this->company->id, 'name' => 'General', 'code' => 'GEN', 'start_time' => '09:00', 'end_time' => '18:00', 'is_default' => true, 'weekly_offs' => [0]]);
        $this->casual = $this->leaveType('CL', ['days_per_year' => 12, 'name' => 'Casual Leave']);
        $this->manager = $this->employee(['employee_code' => 'EMP-M', 'mobile' => '9000000010']);
        $this->employee = $this->employee(['employee_code' => 'EMP-E', 'mobile' => '9000000011', 'reporting_manager_id' => $this->manager->id]);
        $this->managerUser = $this->linkedUser($this->manager, ['hrms.leave-applications.view', 'hrms.leave-applications.approve', 'hrms.leave-applications.reject', 'hrms.leave-balances.view']);
        $this->employeeUser = $this->linkedUser($this->employee, ['hrms.leave-applications.view', 'hrms.leave-applications.create', 'hrms.leave-balances.view']);
        $this->hr = $this->userWith(['hrms.leave-applications.view', 'hrms.leave-applications.approve', 'hrms.leave-applications.reject', 'hrms.leave-applications.update', 'hrms.leave-balances.view', 'hrms.leave-balances.manage', 'hrms.leave-types.view', 'hrms.leave-types.create', 'hrms.leave-types.update', 'hrms.leave-types.delete', 'hrms.attendance.view']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_allocation_is_idempotent_pro_rated_and_carries_forward_up_to_the_limit(): void
    {
        $late = $this->employee(['employee_code' => 'EMP-L', 'mobile' => '9000000012', 'joining_date' => '2026-07-15']);
        $this->casual->update(['max_carry_forward' => 3]);
        LeaveTransaction::query()->create(['employee_id' => $this->employee->id, 'leave_type_id' => $this->casual->id, 'year' => 2025, 'type' => 'allocation', 'days' => 5, 'period' => 'alloc-2025']);

        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE.'/leave-balances/allocate', ['leave_type_id' => $this->casual->id, 'year' => 2026])->assertOk()->assertJsonPath('allocated', 3);
        $this->postJson(self::BASE.'/leave-balances/allocate', ['leave_type_id' => $this->casual->id, 'year' => 2026])->assertOk()->assertJsonPath('allocated', 0);

        $service = app(LeaveBalanceService::class);
        $this->assertSame(15.0, $service->balanceOf($this->employee, $this->casual, 2026));
        $this->assertSame(12.0, $service->balanceOf($this->manager, $this->casual, 2026));
        $this->assertSame(6.0, $service->balanceOf($late, $this->casual, 2026));
        $this->getJson(self::BASE."/leave-balances?employee_id={$this->employee->id}&year=2026")->assertOk()->assertJsonPath('data.0.balance', 15);
    }

    public function test_application_rules_cover_balance_overlap_notice_holidays_and_dates(): void
    {
        $this->grant($this->employee, 3);
        Holiday::query()->create(['company_id' => $this->company->id, 'name' => 'Fest', 'holiday_date' => '2026-12-14']);
        $this->actingAs($this->employeeUser, 'sanctum');

        $this->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-11', 'to_date' => '2026-12-14']))->assertCreated()->assertJsonPath('data.days', 2)->assertJsonPath('data.pending_with', 'manager');
        $this->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-14']))->assertStatus(422)->assertJsonValidationErrors('from_date');
        $this->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-17', 'to_date' => '2026-12-18']))->assertStatus(422)->assertJsonValidationErrors('leave_type_id');
        $this->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-13']))->assertStatus(422)->assertJsonValidationErrors('from_date');
        $this->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-30', 'to_date' => '2027-01-02']))->assertStatus(422)->assertJsonValidationErrors('to_date');
        $this->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-10-01']))->assertStatus(422)->assertJsonValidationErrors('from_date');
        $this->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-17', 'half_day_session' => 'first', 'to_date' => '2026-12-17']))->assertCreated()->assertJsonPath('data.days', 0.5);
        $this->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-17', 'half_day_session' => 'first', 'to_date' => '2026-12-17']))->assertStatus(422);
        $this->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-17', 'half_day_session' => 'second', 'to_date' => '2026-12-17']))->assertCreated();

        $this->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-14', 'to_date' => '2026-12-14', 'half_day_session' => 'first']))->assertStatus(422)->assertJsonValidationErrors('from_date');
        $this->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-13', 'to_date' => '2026-12-13', 'half_day_session' => 'first']))->assertStatus(422)->assertJsonValidationErrors('from_date');

        $notice = $this->leaveType('PL', ['days_per_year' => 10, 'min_notice_days' => 15]);
        $this->grant($this->employee, 10, $notice);
        $this->postJson(self::BASE.'/leave-applications', $this->application(['leave_type_id' => $notice->id, 'from_date' => '2026-12-21']))->assertStatus(422)->assertJsonValidationErrors('from_date');
        $this->postJson(self::BASE.'/leave-applications', $this->application(['leave_type_id' => $notice->id, 'from_date' => '2026-12-28']))->assertCreated();
    }

    public function test_gender_restricted_leave_and_unpaid_leave_without_balance(): void
    {
        $maternity = $this->leaveType('MAT', ['days_per_year' => 180, 'gender_restriction' => 'female', 'count_off_days' => true]);
        $unpaid = $this->leaveType('LWP', ['is_paid' => false, 'days_per_year' => 0]);
        $this->actingAs($this->employeeUser, 'sanctum');

        $this->postJson(self::BASE.'/leave-applications', $this->application(['leave_type_id' => $maternity->id]))->assertStatus(422)->assertJsonValidationErrors('leave_type_id');
        $this->postJson(self::BASE.'/leave-applications', $this->application(['leave_type_id' => $unpaid->id, 'from_date' => '2026-12-11', 'to_date' => '2026-12-14']))->assertCreated()->assertJsonPath('data.days', 3);
    }

    public function test_hr_cannot_skip_the_manager_level_and_employees_cannot_approve(): void
    {
        $this->grant($this->employee, 5);
        $id = $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-16', 'to_date' => '2026-12-17']))->assertCreated()->json('data.id');
        $this->postJson(self::BASE."/leave-applications/{$id}/approve")->assertForbidden();
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE."/leave-applications/{$id}/approve")->assertStatus(422);
    }

    public function test_manager_then_hr_approval_flow(): void
    {
        $this->grant($this->employee, 5);
        $id = $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-16', 'to_date' => '2026-12-17']))->assertCreated()->json('data.id');
        $stranger = $this->linkedUser($this->employee(['employee_code' => 'EMP-S', 'mobile' => '9000000013']), ['hrms.leave-applications.view', 'hrms.leave-applications.approve']);

        $this->actingAs($stranger, 'sanctum')->postJson(self::BASE."/leave-applications/{$id}/approve")->assertForbidden();
        $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE."/leave-applications/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.pending_with', 'hr');
        $this->assertSame(5.0, app(LeaveBalanceService::class)->balanceOf($this->employee, $this->casual, 2026));
        $this->postJson(self::BASE."/leave-applications/{$id}/approve")->assertStatus(422);

        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE."/leave-applications/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonCount(2, 'data.approvals');
        $this->assertSame(3.0, app(LeaveBalanceService::class)->balanceOf($this->employee, $this->casual, 2026));
        $this->assertSame(1, LeaveTransaction::query()->where('application_id', $id)->where('type', 'deduction')->count());
        $this->postJson(self::BASE."/leave-applications/{$id}/approve")->assertStatus(422);
    }

    public function test_rejection_needs_a_reason_and_pending_leave_reserves_balance(): void
    {
        $this->grant($this->employee, 2);
        $this->actingAs($this->employeeUser, 'sanctum');
        $first = $this->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-16', 'to_date' => '2026-12-17']))->assertCreated()->json('data.id');
        $this->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-21']))->assertStatus(422)->assertJsonValidationErrors('leave_type_id');
        $this->getJson(self::BASE.'/leave-balances?year=2026')->assertJsonPath('data.0.pending', 2)->assertJsonPath('data.0.available', 0);

        $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE."/leave-applications/{$first}/reject")->assertStatus(422)->assertJsonValidationErrors('note');
        $this->postJson(self::BASE."/leave-applications/{$first}/reject", ['note' => 'Busy period'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-21']))->assertCreated();
    }

    public function test_cancelling_approved_leave_reverses_the_deduction_once(): void
    {
        $this->grant($this->employee, 5);
        $id = $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-16', 'to_date' => '2026-12-16']))->json('data.id');
        $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE."/leave-applications/{$id}/approve");
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE."/leave-applications/{$id}/approve")->assertOk();
        $service = app(LeaveBalanceService::class);
        $this->assertSame(4.0, $service->balanceOf($this->employee, $this->casual, 2026));

        $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE."/leave-applications/{$id}/cancel")->assertForbidden();
        $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE."/leave-applications/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(5.0, $service->balanceOf($this->employee, $this->casual, 2026));
        $this->postJson(self::BASE."/leave-applications/{$id}/cancel")->assertStatus(422);
        $this->assertSame(1, LeaveTransaction::query()->where('application_id', $id)->where('type', 'reversal')->count());
    }

    public function test_started_leave_can_only_be_cancelled_by_hr(): void
    {
        $this->grant($this->employee, 5);
        $application = LeaveApplication::query()->create(['employee_id' => $this->employee->id, 'leave_type_id' => $this->casual->id, 'from_date' => '2026-12-02', 'to_date' => '2026-12-02', 'days' => 1, 'reason' => 'x', 'status' => 'approved', 'levels' => ['hr'], 'current_level' => 0]);
        $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE."/leave-applications/{$application->id}/cancel")->assertStatus(422);
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE."/leave-applications/{$application->id}/cancel")->assertOk();
    }

    public function test_approved_leave_is_reflected_in_the_attendance_summary_not_as_absent(): void
    {
        $this->grant($this->employee, 5);
        LeaveApplication::query()->create(['employee_id' => $this->employee->id, 'leave_type_id' => $this->casual->id, 'from_date' => '2026-12-02', 'to_date' => '2026-12-03', 'days' => 2, 'reason' => 'x', 'status' => 'approved', 'levels' => ['hr'], 'current_level' => 0]);
        Attendance::query()->create(['employee_id' => $this->employee->id, 'attendance_date' => '2026-12-01', 'check_in_at' => '2026-12-01 09:00', 'check_out_at' => '2026-12-01 18:00', 'status' => 'present', 'approval_status' => 'approved']);

        $days = collect($this->actingAs($this->hr, 'sanctum')->getJson(self::BASE."/attendance/summary?month=2026-12&employee_id={$this->employee->id}")->json('data.0.days'))->keyBy('date');
        $this->assertSame('leave', $days['2026-12-02']['status']);
        $this->assertSame('absent', $days['2026-12-04']['status']);
    }

    public function test_monthly_accrual_credits_each_month_once(): void
    {
        $monthly = $this->leaveType('EL', ['days_per_year' => 12, 'accrual_type' => 'monthly']);
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE.'/leave-balances/allocate', ['leave_type_id' => $monthly->id, 'year' => 2026])->assertOk();
        $service = app(LeaveBalanceService::class);
        $this->assertSame(0.0, $service->balanceOf($this->employee, $monthly, 2026));

        $this->artisan('hrms:accrue-leave', ['--month' => '2026-11'])->assertSuccessful();
        $this->artisan('hrms:accrue-leave', ['--month' => '2026-11'])->assertSuccessful();
        $this->artisan('hrms:accrue-leave', ['--month' => '2026-12'])->assertSuccessful();
        $this->assertSame(2.0, $service->balanceOf($this->employee, $monthly, 2026));
    }

    public function test_opening_balance_and_adjustments_need_permission_and_are_audited(): void
    {
        $payload = ['employee_id' => $this->employee->id, 'leave_type_id' => $this->casual->id, 'year' => 2026, 'kind' => 'opening', 'days' => 4, 'note' => 'Migrated balance'];
        $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE.'/leave-balances/adjust', $payload)->assertForbidden();
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE.'/leave-balances/adjust', $payload)->assertCreated();
        $this->postJson(self::BASE.'/leave-balances/adjust', $payload)->assertStatus(422)->assertJsonValidationErrors('kind');
        $this->postJson(self::BASE.'/leave-balances/adjust', [...$payload, 'kind' => 'adjustment', 'days' => -1.5])->assertCreated();
        $this->postJson(self::BASE.'/leave-balances/adjust', [...$payload, 'kind' => 'adjustment', 'note' => ''])->assertStatus(422);
        $this->assertSame(2.5, app(LeaveBalanceService::class)->balanceOf($this->employee, $this->casual, 2026));
        $this->getJson(self::BASE."/leave-balances/transactions?employee_id={$this->employee->id}&year=2026")->assertOk()->assertJsonCount(2, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'hrms.leave-balance.opening']);
    }

    public function test_leave_type_and_policy_configuration_rules(): void
    {
        $this->actingAs($this->hr, 'sanctum');
        $type = ['company_id' => $this->company->id, 'name' => 'Sick Leave', 'code' => 'SL', 'days_per_year' => 8, 'is_paid' => true];
        $this->postJson(self::BASE.'/leave-types', $type)->assertCreated();
        $this->postJson(self::BASE.'/leave-types', $type)->assertStatus(422)->assertJsonValidationErrors('code');
        $this->deleteJson(self::BASE."/leave-types/{$this->casual->id}")->assertOk();

        $this->grant($this->employee, 3, $this->leaveType('XL', ['days_per_year' => 1]));
        $used = LeaveType::query()->where('code', 'XL')->first();
        $this->deleteJson(self::BASE."/leave-types/{$used->id}")->assertStatus(422);

        $hrOnly = ['company_id' => $this->company->id, 'name' => 'HR only', 'levels' => ['hr'], 'is_default' => true];
        $this->actingAs($this->userWith(['hrms.leave-types.view', 'hrms.leave-types.create']), 'sanctum')->postJson(self::BASE.'/leave-policies', $hrOnly)->assertCreated();
        $this->postJson(self::BASE.'/leave-policies', [...$hrOnly, 'name' => 'Bad', 'levels' => ['boss']])->assertStatus(422);
        $this->assertSame(1, LeavePolicy::query()->where('is_default', true)->count());
    }

    public function test_single_level_default_policy_and_calendar_and_scope(): void
    {
        LeavePolicy::query()->create(['company_id' => $this->company->id, 'name' => 'HR only', 'levels' => ['hr'], 'is_default' => true]);
        $this->grant($this->employee, 5);
        $id = $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE.'/leave-applications', $this->application(['from_date' => '2026-12-16']))->assertCreated()->assertJsonPath('data.levels', ['hr'])->json('data.id');
        Holiday::query()->create(['company_id' => $this->company->id, 'name' => 'Fest', 'holiday_date' => '2026-12-25']);

        $calendar = $this->getJson(self::BASE.'/leave-applications/calendar?month=2026-12')->assertOk()->json('data');
        $this->assertCount(1, $calendar['applications']);
        $this->assertSame('Fest', $calendar['holidays'][0]['name']);
        $this->getJson(self::BASE.'/leave-applications?awaiting_me=1')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->hr, 'sanctum')->getJson(self::BASE.'/leave-applications?awaiting_me=1')->assertOk()->assertJsonCount(1, 'data');

        $other = Company::query()->create(['name' => 'Other', 'code' => 'OTH']);
        $outsider = $this->userWith(['hrms.leave-applications.view'], false);
        UserScope::query()->create(['user_id' => $outsider->id, 'company_id' => $other->id]);
        $this->actingAs($outsider, 'sanctum')->getJson(self::BASE.'/leave-applications')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::BASE."/leave-applications/{$id}")->assertForbidden();
        $this->actingAs($this->userWith(['hrms.profile.view']), 'sanctum')->getJson(self::BASE.'/leave-applications')->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function test_leave_attachments_follow_ownership_status_and_limit(): void
    {
        Storage::fake('local');
        $this->grant($this->employee, 5);
        $this->actingAs($this->employeeUser, 'sanctum');
        $id = $this->postJson(self::BASE.'/leave-applications', $this->application())->assertCreated()->json('data.id');
        $file = fn () => UploadedFile::fake()->create('note.pdf', 50, 'application/pdf');

        $this->post(self::BASE."/leave-applications/{$id}/attachments", ['file' => $file()], ['Accept' => 'application/json'])->assertOk()->assertJsonCount(1, 'data.attachments');
        $attachmentId = $this->getJson(self::BASE."/leave-applications/{$id}")->json('data.attachments.0.id');
        $this->get(self::BASE."/leave-applications/{$id}/attachments/{$attachmentId}")->assertOk();
        $this->post(self::BASE."/leave-applications/{$id}/attachments", ['file' => UploadedFile::fake()->create('x.exe', 5)], ['Accept' => 'application/json'])->assertStatus(422);

        app(SettingsService::class)->update($this->hr, ['leave.max_attachments' => 1], []);
        $this->post(self::BASE."/leave-applications/{$id}/attachments", ['file' => $file()], ['Accept' => 'application/json'])->assertStatus(422);

        $this->actingAs($this->managerUser, 'sanctum');
        $this->get(self::BASE."/leave-applications/{$id}/attachments/{$attachmentId}")->assertOk();
        $this->post(self::BASE."/leave-applications/{$id}/attachments", ['file' => $file()], ['Accept' => 'application/json'])->assertForbidden();

        $this->actingAs($this->employeeUser, 'sanctum');
        $this->deleteJson(self::BASE."/leave-applications/{$id}/attachments/{$attachmentId}")->assertOk()->assertJsonCount(0, 'data.attachments');
    }

    private function leaveType(string $code, array $overrides = []): LeaveType
    {
        return LeaveType::query()->create(array_merge(['company_id' => $this->company->id, 'name' => $code.' Leave', 'code' => $code, 'is_paid' => true, 'days_per_year' => 12, 'accrual_type' => 'yearly', 'allow_half_day' => true], $overrides));
    }

    private function grant(Employee $employee, float $days, ?LeaveType $type = null): void
    {
        LeaveTransaction::query()->create(['employee_id' => $employee->id, 'leave_type_id' => ($type ?? $this->casual)->id, 'year' => 2026, 'type' => 'allocation', 'days' => $days, 'period' => 'alloc-2026']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function application(array $overrides = []): array
    {
        return array_merge(['leave_type_id' => $this->casual->id, 'from_date' => '2026-12-16', 'reason' => 'Family function'], $overrides);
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
