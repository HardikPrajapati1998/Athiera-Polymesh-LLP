<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Modules\HRMS\Models\Attendance;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Holiday;
use App\Modules\HRMS\Models\Shift;
use App\Modules\HRMS\Models\UserScope;
use App\Modules\HRMS\Support\AttendanceCalculator;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HrmsAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/hrms';

    private Company $company;

    private Branch $branch;

    private Department $department;

    private Designation $designation;

    private Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
        Carbon::setTestNow('2026-12-09 09:05:00');
        $this->company = Company::query()->create(['name' => 'Company A', 'code' => 'ALP']);
        $this->branch = Branch::query()->create(['company_id' => $this->company->id, 'name' => 'HQ', 'code' => 'HQ']);
        $this->department = Department::query()->create(['company_id' => $this->company->id, 'name' => 'Finance', 'code' => 'FIN']);
        $this->designation = Designation::query()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id, 'name' => 'Accountant']);
        $this->shift = $this->shift('GEN', '09:00', '18:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_calculator_handles_grace_late_early_half_day_overtime_and_overnight(): void
    {
        $calculator = new AttendanceCalculator;
        $day = Carbon::parse('2026-12-09');

        $onTime = $calculator->calculate($this->shift, $day, Carbon::parse('2026-12-09 09:10'), Carbon::parse('2026-12-09 18:10'));
        $this->assertSame(['present', 0, 0, 480], [$onTime['status'], $onTime['late_minutes'], $onTime['early_minutes'], $onTime['worked_minutes']]);

        $late = $calculator->calculate($this->shift, $day, Carbon::parse('2026-12-09 09:30'), Carbon::parse('2026-12-09 19:30'));
        $this->assertSame([30, 540, 60, 'present'], [$late['late_minutes'], $late['worked_minutes'], $late['overtime_minutes'], $late['status']]);

        $overtime = $calculator->calculate($this->shift, $day, Carbon::parse('2026-12-09 09:00'), Carbon::parse('2026-12-09 19:30'));
        $this->assertSame(90, $overtime['overtime_minutes']);

        $half = $calculator->calculate($this->shift, $day, Carbon::parse('2026-12-09 09:00'), Carbon::parse('2026-12-09 13:00'));
        $this->assertSame(['half_day', 240, 300], [$half['status'], $half['worked_minutes'], $half['early_minutes']]);

        $short = $calculator->calculate($this->shift, $day, Carbon::parse('2026-12-09 09:00'), Carbon::parse('2026-12-09 10:00'));
        $this->assertSame('absent', $short['status']);
        $this->assertSame('incomplete', $calculator->calculate($this->shift, $day, Carbon::parse('2026-12-09 09:00'), null)['status']);

        $night = $this->shift('NGT', '22:00', '06:00', 420);
        $window = $calculator->window($night, $day);
        $this->assertSame('2026-12-10 06:00', $window[1]->format('Y-m-d H:i'));
        $result = $calculator->calculate($night, $day, Carbon::parse('2026-12-09 22:00'), Carbon::parse('2026-12-10 06:05'));
        $this->assertSame(['present', 425, 0, 0], [$result['status'], $result['worked_minutes'], $result['late_minutes'], $result['early_minutes']]);
    }

    public function test_employee_checks_in_and_out_once_per_day_with_calculation(): void
    {
        $user = $this->employeeUser();
        $this->actingAs($user, 'sanctum')->getJson(self::BASE.'/attendance/today')->assertOk()->assertJsonPath('data.linked', true)->assertJsonPath('data.record', null);
        $this->postJson(self::BASE.'/attendance/check-out')->assertStatus(422);
        $this->postJson(self::BASE.'/attendance/check-in')->assertCreated()->assertJsonPath('data.status', 'incomplete')->assertJsonPath('data.late_minutes', 0)->assertJsonPath('data.approval_status', 'approved');
        $this->postJson(self::BASE.'/attendance/check-in')->assertStatus(422)->assertJsonValidationErrors('attendance');

        Carbon::setTestNow('2026-12-09 18:10:00');
        $this->postJson(self::BASE.'/attendance/check-out')->assertOk()->assertJsonPath('data.status', 'present')->assertJsonPath('data.worked_minutes', 485);
        $this->postJson(self::BASE.'/attendance/check-in')->assertStatus(422);
        $this->assertDatabaseHas('hrms_attendance_logs', ['action' => 'check_out']);
        $this->getJson(self::BASE.'/attendance')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_overnight_shift_check_out_belongs_to_the_start_date(): void
    {
        $night = $this->shift('NGT', '22:00', '06:00', 420);
        $employee = $this->employee(['shift_id' => $night->id]);
        $user = $this->linkedUser($employee, ['hrms.attendance.view', 'hrms.attendance.create']);

        Carbon::setTestNow('2026-12-09 22:00:00');
        $this->actingAs($user, 'sanctum')->postJson(self::BASE.'/attendance/check-in')->assertCreated();
        Carbon::setTestNow('2026-12-10 00:30:00');
        $this->postJson(self::BASE.'/attendance/check-in')->assertStatus(422);
        Carbon::setTestNow('2026-12-10 06:05:00');
        $this->postJson(self::BASE.'/attendance/check-out')->assertOk()->assertJsonPath('data.attendance_date', '2026-12-09')->assertJsonPath('data.status', 'present');
        $this->assertSame(1, Attendance::query()->count());
    }

    public function test_check_in_requires_a_linked_active_employee(): void
    {
        $this->actingAs($this->userWith(['hrms.attendance.view', 'hrms.attendance.create']), 'sanctum')->postJson(self::BASE.'/attendance/check-in')->assertStatus(422);
        $inactive = $this->employee(['status' => 'inactive']);
        $this->actingAs($this->linkedUser($inactive, ['hrms.attendance.view', 'hrms.attendance.create']), 'sanctum')->postJson(self::BASE.'/attendance/check-in')->assertStatus(422);
        $this->actingAs($this->userWith(['hrms.profile.view']), 'sanctum')->postJson(self::BASE.'/attendance/check-in')->assertForbidden();
    }

    public function test_manual_entry_needs_approval_unless_entered_by_an_approver_and_blocks_self_approval(): void
    {
        $employee = $this->employee();
        $own = $this->linkedUser($employee, ['hrms.attendance.view', 'hrms.attendance.create', 'hrms.attendance.approve']);
        $payload = ['employee_id' => $employee->id, 'attendance_date' => '2026-12-08', 'check_in_at' => '2026-12-08 09:00', 'check_out_at' => '2026-12-08 18:30', 'remarks' => 'Forgot to punch'];

        $id = $this->actingAs($own, 'sanctum')->postJson(self::BASE.'/attendance', $payload)->assertCreated()
            ->assertJsonPath('data.approval_status', 'pending')->assertJsonPath('data.source', 'manual')->json('data.id');
        $this->postJson(self::BASE.'/attendance', $payload)->assertStatus(422)->assertJsonValidationErrors('attendance_date');
        $this->postJson(self::BASE."/attendance/{$id}/approve")->assertStatus(422);
        $this->postJson(self::BASE.'/attendance', [...$payload, 'attendance_date' => '2026-12-20', 'check_in_at' => '2026-12-20 09:00', 'check_out_at' => null])->assertStatus(422);

        $hr = $this->userWith(['hrms.attendance.view', 'hrms.attendance.create', 'hrms.attendance.approve', 'hrms.attendance.reject']);
        $this->actingAs($hr, 'sanctum')->postJson(self::BASE."/attendance/{$id}/reject")->assertStatus(422)->assertJsonValidationErrors('note');
        $this->postJson(self::BASE."/attendance/{$id}/approve")->assertOk()->assertJsonPath('data.approval_status', 'approved');
        $this->postJson(self::BASE."/attendance/{$id}/approve")->assertStatus(422);

        $second = $this->postJson(self::BASE.'/attendance', [...$payload, 'attendance_date' => '2026-12-07', 'check_in_at' => '2026-12-07 09:00', 'check_out_at' => '2026-12-07 18:00'])->assertCreated()->assertJsonPath('data.approval_status', 'approved');
        $this->assertNotNull($second->json('data.id'));
    }

    public function test_only_the_reporting_manager_or_hr_can_approve_and_the_log_keeps_history(): void
    {
        $manager = $this->employee(['employee_code' => 'EMP-M']);
        $managerUser = $this->linkedUser($manager, ['hrms.attendance.view', 'hrms.attendance.approve', 'hrms.attendance-corrections.view']);
        $employee = $this->employee(['reporting_manager_id' => $manager->id, 'employee_code' => 'EMP-E', 'mobile' => '9000000002']);
        $stranger = $this->linkedUser($this->employee(['employee_code' => 'EMP-S', 'mobile' => '9000000003']), ['hrms.attendance.view', 'hrms.attendance.approve']);
        $id = $this->actingAs($this->userWith(['hrms.attendance.create', 'hrms.attendance.view', 'hrms.attendance.update', 'hrms.attendance.delete']), 'sanctum')
            ->postJson(self::BASE.'/attendance', ['employee_id' => $employee->id, 'attendance_date' => '2026-12-08', 'check_in_at' => '2026-12-08 09:00', 'check_out_at' => '2026-12-08 12:00'])->assertCreated()->json('data.id');
        $this->putJson(self::BASE."/attendance/{$id}", ['check_out_at' => '2026-12-08 18:00'])->assertOk()->assertJsonPath('data.status', 'present');

        $this->actingAs($stranger, 'sanctum')->postJson(self::BASE."/attendance/{$id}/approve")->assertForbidden();
        $this->actingAs($managerUser, 'sanctum')->postJson(self::BASE."/attendance/{$id}/approve")->assertOk();
        $this->getJson(self::BASE."/attendance/{$id}/logs")->assertOk()->assertJsonCount(3, 'data');
        $this->actingAs($managerUser, 'sanctum')->deleteJson(self::BASE."/attendance/{$id}")->assertForbidden();
    }

    public function test_correction_request_is_approved_by_a_manager_and_updates_the_record(): void
    {
        $manager = $this->employee(['employee_code' => 'EMP-M']);
        $managerUser = $this->linkedUser($manager, ['hrms.attendance.view', 'hrms.attendance.approve', 'hrms.attendance-corrections.view', 'hrms.attendance-corrections.approve', 'hrms.attendance-corrections.reject']);
        $employee = $this->employee(['reporting_manager_id' => $manager->id, 'employee_code' => 'EMP-E', 'mobile' => '9000000002']);
        $user = $this->linkedUser($employee, ['hrms.attendance.view', 'hrms.attendance-corrections.view', 'hrms.attendance-corrections.create', 'hrms.attendance-corrections.approve']);
        $payload = ['attendance_date' => '2026-12-08', 'requested_check_in' => '2026-12-08 09:00', 'requested_check_out' => '2026-12-08 18:00', 'reason' => 'Machine was down'];

        $id = $this->actingAs($user, 'sanctum')->postJson(self::BASE.'/attendance-corrections', $payload)->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->postJson(self::BASE.'/attendance-corrections', $payload)->assertStatus(422);
        $this->postJson(self::BASE.'/attendance-corrections', [...$payload, 'attendance_date' => '2026-09-01', 'requested_check_in' => '2026-09-01 09:00', 'requested_check_out' => '2026-09-01 18:00'])->assertStatus(422);
        $this->postJson(self::BASE."/attendance-corrections/{$id}/approve")->assertStatus(422);

        $this->actingAs($managerUser, 'sanctum')->postJson(self::BASE."/attendance-corrections/{$id}/reject")->assertStatus(422)->assertJsonValidationErrors('note');
        $this->postJson(self::BASE."/attendance-corrections/{$id}/approve", ['note' => 'ok'])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertDatabaseHas('hrms_attendance', ['employee_id' => $employee->id, 'source' => 'correction', 'status' => 'present', 'approval_status' => 'approved']);
        $this->postJson(self::BASE."/attendance-corrections/{$id}/approve")->assertStatus(422);
    }

    public function test_monthly_summary_never_marks_holidays_weekly_offs_or_future_days_absent(): void
    {
        $employee = $this->employee();
        Holiday::query()->create(['company_id' => $this->company->id, 'name' => 'Festival', 'holiday_date' => '2026-12-03', 'type' => 'public']);
        Holiday::query()->create(['company_id' => $this->company->id, 'name' => 'Other branch', 'holiday_date' => '2026-12-04', 'type' => 'public', 'branch_id' => Branch::query()->create(['company_id' => $this->company->id, 'name' => 'B2', 'code' => 'B2'])->id]);
        Attendance::query()->create(['employee_id' => $employee->id, 'attendance_date' => '2026-12-02', 'check_in_at' => '2026-12-02 09:00', 'check_out_at' => '2026-12-02 18:00', 'status' => 'present', 'worked_minutes' => 480, 'approval_status' => 'approved']);
        Attendance::query()->create(['employee_id' => $employee->id, 'attendance_date' => '2026-12-07', 'check_in_at' => '2026-12-07 09:00', 'check_out_at' => '2026-12-07 18:00', 'status' => 'present', 'worked_minutes' => 480, 'approval_status' => 'pending']);

        $response = $this->actingAs($this->superAdmin(), 'sanctum')->getJson(self::BASE."/attendance/summary?month=2026-12&employee_id={$employee->id}")->assertOk();
        $totals = $response->json('data.0.totals');
        $this->assertSame(1, $totals['present']);
        $this->assertSame(1, $totals['holiday']);
        $this->assertSame(1, $totals['weekly_off']);
        $this->assertSame(1, $totals['pending_approval']);
        $this->assertSame(4, $totals['absent']);
        $this->assertSame(3.0, (float) $totals['payable_days']);
        $days = collect($response->json('data.0.days'))->keyBy('date');
        $this->assertSame('upcoming', $days['2026-12-20']['status']);
        $this->assertSame('weekly_off', $days['2026-12-06']['status']);
        $this->assertSame('absent', $days['2026-12-04']['status']);
    }

    public function test_employees_only_see_their_own_attendance_and_unauthorised_users_are_blocked(): void
    {
        $mine = $this->employee();
        $other = $this->employee(['employee_code' => 'EMP-O', 'mobile' => '9000000009']);
        foreach ([$mine, $other] as $employee) {
            Attendance::query()->create(['employee_id' => $employee->id, 'attendance_date' => '2026-12-08', 'check_in_at' => '2026-12-08 09:00', 'status' => 'incomplete', 'approval_status' => 'approved']);
        }

        $this->getJson(self::BASE.'/attendance')->assertUnauthorized();
        $this->actingAs($this->userWith(['hrms.profile.view']), 'sanctum')->getJson(self::BASE.'/attendance')->assertForbidden();
        $this->actingAs($this->linkedUser($mine, ['hrms.attendance.view']), 'sanctum')->getJson(self::BASE.'/attendance')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.employee_id', $mine->id);
    }

    public function test_shift_and_holiday_rules(): void
    {
        $this->actingAs($this->superAdmin(), 'sanctum');
        $shift = ['company_id' => $this->company->id, 'name' => 'Evening', 'code' => 'EVE', 'start_time' => '14:00', 'end_time' => '23:00', 'weekly_offs' => [0, 6], 'is_default' => true];
        $id = $this->postJson(self::BASE.'/shifts', $shift)->assertCreated()->assertJsonPath('data.weekly_offs', [0, 6])->json('data.id');
        $this->postJson(self::BASE.'/shifts', $shift)->assertStatus(422)->assertJsonValidationErrors('code');
        $this->assertFalse($this->shift->fresh()->is_default);
        $this->employee(['shift_id' => $id]);
        $this->deleteJson(self::BASE."/shifts/{$id}")->assertStatus(422);

        $holiday = ['company_id' => $this->company->id, 'name' => 'Diwali', 'holiday_date' => '2026-11-08', 'type' => 'public'];
        $this->postJson(self::BASE.'/holidays', $holiday)->assertCreated();
        $this->postJson(self::BASE.'/holidays', $holiday)->assertStatus(422)->assertJsonValidationErrors('holiday_date');
        $this->getJson(self::BASE.'/holidays')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_company_scope_limits_shifts_and_holidays(): void
    {
        $other = Company::query()->create(['name' => 'Other', 'code' => 'OTH']);
        Holiday::query()->create(['company_id' => $this->company->id, 'name' => 'Festival', 'holiday_date' => '2026-12-03']);
        $user = $this->userWith(['hrms.holidays.view', 'hrms.shifts.view'], false);
        UserScope::query()->create(['user_id' => $user->id, 'company_id' => $other->id]);

        $this->actingAs($user, 'sanctum')->getJson(self::BASE.'/holidays')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::BASE.'/shifts')->assertOk()->assertJsonCount(0, 'data');
    }

    private function shift(string $code, string $start, string $end, int $full = 480): Shift
    {
        return Shift::query()->create(['company_id' => $this->company->id, 'name' => $code, 'code' => $code, 'start_time' => $start, 'end_time' => $end, 'grace_minutes' => 10, 'break_minutes' => 60, 'full_day_minutes' => $full, 'half_day_minutes' => 240, 'overtime_after_minutes' => 30, 'is_default' => $code === 'GEN', 'weekly_offs' => [0]]);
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

    private function employeeUser(): User
    {
        return $this->linkedUser($this->employee(), ['hrms.attendance.view', 'hrms.attendance.create']);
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

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('slug', 'erp-super-admin')->firstOrFail());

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
