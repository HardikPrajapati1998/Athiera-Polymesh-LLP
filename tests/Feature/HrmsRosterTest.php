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
use App\Modules\HRMS\Models\EmployeeShift;
use App\Modules\HRMS\Models\Roster;
use App\Modules\HRMS\Models\Shift;
use App\Modules\HRMS\Models\UserScope;
use App\Modules\HRMS\Support\ShiftResolver;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HrmsRosterTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/hrms';

    private Company $company;

    private Branch $branch;

    private Department $department;

    private Designation $designation;

    private Shift $night;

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
        $this->night = Shift::query()->create(['company_id' => $this->company->id, 'name' => 'Night', 'code' => 'NGT', 'start_time' => '22:00', 'end_time' => '06:00', 'full_day_minutes' => 420, 'weekly_offs' => [0]]);
        $this->manager = $this->employee(['employee_code' => 'EMP-M', 'mobile' => '9000000010']);
        $this->employee = $this->employee(['employee_code' => 'EMP-E', 'mobile' => '9000000011', 'reporting_manager_id' => $this->manager->id]);
        $this->managerUser = $this->linkedUser($this->manager, ['hrms.shifts.view', 'hrms.rosters.view', 'hrms.rosters.create', 'hrms.rosters.approve', 'hrms.shift-requests.view', 'hrms.shift-requests.approve', 'hrms.shift-requests.reject']);
        $this->employeeUser = $this->linkedUser($this->employee, ['hrms.shifts.view', 'hrms.rosters.view', 'hrms.shift-requests.view', 'hrms.shift-requests.create', 'hrms.attendance.view', 'hrms.attendance.create']);
        $this->hr = $this->userWith(['hrms.shifts.view', 'hrms.shifts.update', 'hrms.rosters.view', 'hrms.rosters.create', 'hrms.rosters.approve', 'hrms.rosters.delete', 'hrms.shift-requests.view', 'hrms.shift-requests.approve', 'hrms.shift-requests.reject']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_resolver_precedence_roster_then_assignment_then_default(): void
    {
        $resolver = app(ShiftResolver::class);
        $day = Carbon::parse('2026-12-10');
        $this->assertSame('GEN', $resolver->forDate($this->employee, $day)->code);

        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE.'/shift-assignments', ['employee_id' => $this->employee->id, 'shift_id' => $this->night->id, 'effective_from' => '2026-12-09', 'effective_to' => '2026-12-11'])->assertCreated();
        $this->assertSame('NGT', $resolver->forDate($this->employee, $day)->code);
        $this->assertSame('GEN', $resolver->forDate($this->employee, Carbon::parse('2026-12-12'))->code, 'temporary assignment reverts');

        $general = Shift::query()->where('code', 'GEN')->first();
        $this->postJson(self::BASE.'/rosters/bulk', ['employee_ids' => [$this->employee->id], 'from_date' => '2026-12-10', 'to_date' => '2026-12-10', 'shift_id' => $general->id])->assertCreated()->assertJsonPath('data.created', 1);
        $this->assertSame('GEN', $resolver->forDate($this->employee, $day)->code, 'approved roster beats assignment');
    }

    public function test_roster_off_day_is_a_weekly_off_and_pending_entries_do_not_count(): void
    {
        $this->actingAs($this->employeeUser, 'sanctum');
        $this->postJson(self::BASE.'/rosters/bulk', ['employee_ids' => [$this->employee->id], 'from_date' => '2026-12-10', 'to_date' => '2026-12-10', 'is_off' => true])->assertForbidden();

        $this->actingAs($this->managerUser, 'sanctum');
        $this->postJson(self::BASE.'/rosters/bulk', ['employee_ids' => [$this->employee->id], 'from_date' => '2026-12-10', 'to_date' => '2026-12-11', 'is_off' => true])->assertCreated();
        $info = app(ShiftResolver::class)->range($this->employee, Carbon::parse('2026-12-10'), Carbon::parse('2026-12-11'));
        $this->assertTrue($info['2026-12-10']['off']);
        $this->assertSame('roster', $info['2026-12-10']['source']);

        Roster::query()->update(['status' => 'pending']);
        $info = app(ShiftResolver::class)->range($this->employee, Carbon::parse('2026-12-10'), Carbon::parse('2026-12-11'));
        $this->assertFalse($info['2026-12-10']['off']);
    }

    public function test_bulk_roster_validates_choice_range_horizon_and_skips_attendance_days(): void
    {
        $this->actingAs($this->hr, 'sanctum');
        $base = ['employee_ids' => [$this->employee->id], 'from_date' => '2026-12-10', 'to_date' => '2026-12-10'];
        $this->postJson(self::BASE.'/rosters/bulk', $base)->assertStatus(422)->assertJsonValidationErrors('shift_id');
        $this->postJson(self::BASE.'/rosters/bulk', [...$base, 'shift_id' => $this->night->id, 'is_off' => true])->assertStatus(422);
        $this->postJson(self::BASE.'/rosters/bulk', [...$base, 'from_date' => '2026-12-01', 'to_date' => '2026-12-05', 'shift_id' => $this->night->id])->assertStatus(422)->assertJsonValidationErrors('from_date');
        $this->postJson(self::BASE.'/rosters/bulk', [...$base, 'to_date' => '2027-03-30', 'shift_id' => $this->night->id])->assertStatus(422)->assertJsonValidationErrors('from_date');
        $this->postJson(self::BASE.'/rosters/bulk', [...$base, 'to_date' => '2027-02-20', 'from_date' => '2026-12-10', 'shift_id' => $this->night->id])->assertStatus(422);

        Attendance::query()->create(['employee_id' => $this->employee->id, 'shift_id' => $this->night->id, 'attendance_date' => '2026-12-10', 'check_in_at' => '2026-12-10 09:00:00', 'status' => 'incomplete', 'approval_status' => 'approved', 'source' => 'web']);
        $this->postJson(self::BASE.'/rosters/bulk', [...$base, 'to_date' => '2026-12-11', 'shift_id' => $this->night->id])->assertCreated()->assertJsonPath('data.created', 1)->assertJsonPath('data.skipped', 1);
        $this->postJson(self::BASE.'/rosters/bulk', [...$base, 'from_date' => '2026-12-11', 'to_date' => '2026-12-11', 'is_off' => true])->assertCreated()->assertJsonPath('data.updated', 1);
    }

    public function test_roster_approval_flow_blocks_self_approval_and_needs_a_rejection_reason(): void
    {
        $this->actingAs($this->managerUser, 'sanctum');
        $this->employeeRoster($this->manager);
        $own = Roster::query()->where('employee_id', $this->manager->id)->first();
        $this->assertSame('pending', $own->status);
        $this->postJson(self::BASE."/rosters/{$own->id}/approve")->assertStatus(422);

        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE."/rosters/{$own->id}/reject")->assertStatus(422)->assertJsonValidationErrors('note');
        $this->postJson(self::BASE."/rosters/{$own->id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->postJson(self::BASE."/rosters/{$own->id}/approve")->assertStatus(422);

        $this->employeeRoster($this->employee);
        $other = Roster::query()->where('employee_id', $this->employee->id)->first();
        $other->update(['status' => 'pending']);
        $this->postJson(self::BASE.'/rosters/approve', ['ids' => [$other->id]])->assertOk()->assertJsonPath('approved', 1);
        $this->assertSame('approved', $other->fresh()->status);
        $this->deleteJson(self::BASE."/rosters/{$other->id}")->assertOk();
    }

    public function test_department_wide_assignment_keeps_history_and_cannot_duplicate(): void
    {
        $this->employee(['employee_code' => 'EMP-X', 'mobile' => '9000000020']);
        $this->employee(['employee_code' => 'EMP-Y', 'mobile' => '9000000021', 'status' => 'inactive']);
        $this->actingAs($this->hr, 'sanctum');
        $payload = ['shift_id' => $this->night->id, 'department_id' => $this->department->id, 'effective_from' => '2026-12-14'];
        $this->postJson(self::BASE.'/shift-assignments/bulk', $payload)->assertOk()->assertJsonPath('assigned', 3);
        $this->postJson(self::BASE.'/shift-assignments/bulk', $payload)->assertOk()->assertJsonPath('assigned', 0);
        $this->postJson(self::BASE.'/shift-assignments/bulk', ['shift_id' => $this->night->id, 'effective_from' => '2026-12-14'])->assertStatus(422);
        $this->postJson(self::BASE.'/shift-assignments', ['employee_id' => $this->employee->id, 'shift_id' => $this->night->id, 'effective_from' => '2026-12-14'])->assertStatus(422);
        $this->postJson(self::BASE.'/shift-assignments', ['employee_id' => $this->employee->id, 'shift_id' => $this->night->id, 'effective_from' => '2026-12-01'])->assertStatus(422);

        $this->assertSame('GEN', app(ShiftResolver::class)->forDate($this->employee, Carbon::parse('2026-12-13'))->code);
        $this->assertSame('NGT', app(ShiftResolver::class)->forDate($this->employee, Carbon::parse('2026-12-15'))->code);
        $id = EmployeeShift::query()->where('employee_id', $this->employee->id)->value('id');
        $this->deleteJson(self::BASE."/shift-assignments/{$id}")->assertOk();
        $this->getJson(self::BASE.'/shift-assignments')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_started_assignments_cannot_be_deleted(): void
    {
        $this->actingAs($this->hr, 'sanctum');
        $id = $this->postJson(self::BASE.'/shift-assignments', ['employee_id' => $this->employee->id, 'shift_id' => $this->night->id, 'effective_from' => '2026-12-09'])->assertCreated()->json('data.id');
        $this->deleteJson(self::BASE."/shift-assignments/{$id}")->assertStatus(422);
    }

    public function test_shift_change_request_flow_with_separation_of_duties(): void
    {
        $this->actingAs($this->employeeUser, 'sanctum');
        $body = ['to_shift_id' => $this->night->id, 'effective_from' => '2026-12-14', 'effective_to' => '2026-12-20', 'reason' => 'Childcare timing'];
        $this->postJson(self::BASE.'/shift-requests', [...$body, 'to_shift_id' => Shift::query()->where('code', 'GEN')->value('id')])->assertStatus(422);
        $id = $this->postJson(self::BASE.'/shift-requests', $body)->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.from_shift.code', 'GEN')->json('data.id');
        $this->postJson(self::BASE.'/shift-requests', $body)->assertStatus(422);
        $this->postJson(self::BASE."/shift-requests/{$id}/approve")->assertForbidden();

        $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE."/shift-requests/{$id}/reject")->assertStatus(422)->assertJsonValidationErrors('note');
        $this->postJson(self::BASE."/shift-requests/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->postJson(self::BASE."/shift-requests/{$id}/approve")->assertStatus(422);
        $this->assertSame('NGT', app(ShiftResolver::class)->forDate($this->employee, Carbon::parse('2026-12-15'))->code);
        $this->assertSame('GEN', app(ShiftResolver::class)->forDate($this->employee, Carbon::parse('2026-12-21'))->code);
        $this->assertSame('change_request', EmployeeShift::query()->first()->source);
    }

    public function test_requests_can_be_cancelled_by_owner_and_nobody_decides_their_own(): void
    {
        $this->actingAs($this->managerUser, 'sanctum');
        $own = $this->postJson(self::BASE.'/shift-requests', ['to_shift_id' => $this->night->id, 'effective_from' => '2026-12-14', 'reason' => 'Study'])->status();
        $this->assertSame(403, $own);

        $this->actingAs($this->employeeUser, 'sanctum');
        $id = $this->postJson(self::BASE.'/shift-requests', ['to_shift_id' => $this->night->id, 'effective_from' => '2026-12-14', 'reason' => 'Study'])->assertCreated()->json('data.id');
        $this->postJson(self::BASE."/shift-requests/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson(self::BASE."/shift-requests/{$id}/cancel")->assertStatus(422);
        $this->getJson(self::BASE.'/shift-requests?mine=1')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->hr, 'sanctum')->getJson(self::BASE.'/shift-requests?status=pending')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_overnight_roster_shift_is_used_by_attendance(): void
    {
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE.'/rosters/bulk', ['employee_ids' => [$this->employee->id], 'from_date' => '2026-12-09', 'to_date' => '2026-12-09', 'shift_id' => $this->night->id])->assertCreated();

        Carbon::setTestNow('2026-12-09 22:00:00');
        $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE.'/attendance/check-in')->assertCreated()->assertJsonPath('data.shift.code', 'NGT');
        Carbon::setTestNow('2026-12-10 06:05:00');
        $this->postJson(self::BASE.'/attendance/check-out')->assertOk()->assertJsonPath('data.attendance_date', '2026-12-09')->assertJsonPath('data.status', 'present');
    }

    public function test_calendar_shows_each_day_and_employees_only_see_themselves(): void
    {
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE.'/rosters/bulk', ['employee_ids' => [$this->employee->id], 'from_date' => '2026-12-10', 'to_date' => '2026-12-10', 'shift_id' => $this->night->id])->assertCreated();
        $rows = $this->getJson(self::BASE.'/shift-calendar?month=2026-12')->assertOk()->assertJsonPath('meta.month', '2026-12')->json('data');
        $this->assertCount(2, $rows);
        $mine = collect($rows)->firstWhere('id', $this->employee->id);
        $this->assertCount(31, $mine['days']);
        $this->assertSame('NGT', $mine['days']['2026-12-10']['shift']['code']);
        $this->assertSame('roster', $mine['days']['2026-12-10']['source']);
        $this->assertTrue($mine['days']['2026-12-13']['off']);

        $this->actingAs($this->employeeUser, 'sanctum')->getJson(self::BASE.'/shift-calendar?month=2026-12')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->employee->id);
        $this->getJson(self::BASE.'/shift-calendar?month=bad')->assertStatus(422);
    }

    public function test_permissions_and_company_scope_are_enforced(): void
    {
        $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE.'/shift-assignments', ['employee_id' => $this->employee->id, 'shift_id' => $this->night->id, 'effective_from' => '2026-12-14'])->assertForbidden();
        $this->actingAs($this->userWith(['hrms.profile.view']), 'sanctum')->getJson(self::BASE.'/rosters')->assertForbidden();
        $this->actingAs($this->userWith(['hrms.rosters.view', 'hrms.rosters.create'], false), 'sanctum')->getJson(self::BASE.'/rosters')->assertOk()->assertJsonCount(0, 'data');

        $other = Company::query()->create(['name' => 'Company B', 'code' => 'BCO']);
        $user = $this->userWith(['hrms.shifts.update', 'hrms.shifts.view'], false);
        UserScope::query()->create(['user_id' => $user->id, 'company_id' => $other->id]);
        $this->actingAs($user, 'sanctum')->postJson(self::BASE.'/shift-assignments', ['employee_id' => $this->employee->id, 'shift_id' => $this->night->id, 'effective_from' => '2026-12-14'])->assertStatus(403);
    }

    public function test_leave_chargeable_days_follow_the_roster(): void
    {
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE.'/rosters/bulk', ['employee_ids' => [$this->employee->id], 'from_date' => '2026-12-17', 'to_date' => '2026-12-17', 'is_off' => true])->assertCreated();
        $info = app(ShiftResolver::class)->range($this->employee, Carbon::parse('2026-12-16'), Carbon::parse('2026-12-18'));
        $off = collect($info)->filter(fn (array $day): bool => $day['off'])->keys()->all();
        $this->assertSame(['2026-12-17'], $off);
    }

    private function employeeRoster(Employee $employee): void
    {
        $this->postJson(self::BASE.'/rosters/bulk', ['employee_ids' => [$employee->id], 'from_date' => '2026-12-18', 'to_date' => '2026-12-18', 'shift_id' => $this->night->id])->assertCreated();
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
