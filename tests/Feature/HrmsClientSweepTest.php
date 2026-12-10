<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Modules\HRMS\Models\AttendanceCorrection;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\LeaveTransaction;
use App\Modules\HRMS\Models\LeaveType;
use App\Modules\HRMS\Models\Shift;
use App\Modules\HRMS\Models\UserScope;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Replays the requests the web and mobile screens make against realistic data, as an all-access user and as a plain employee.
 */
class HrmsClientSweepTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Employee $employee;

    protected Employee $manager;

    protected User $admin;

    protected User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
        Carbon::setTestNow('2026-12-09 09:00:00');
        $this->company = Company::query()->create(['name' => 'Company A', 'code' => 'ALP']);
        $branch = Branch::query()->create(['company_id' => $this->company->id, 'name' => 'HQ', 'code' => 'HQ']);
        $department = Department::query()->create(['company_id' => $this->company->id, 'name' => 'Finance', 'code' => 'FIN']);
        $designation = Designation::query()->create(['company_id' => $this->company->id, 'department_id' => $department->id, 'name' => 'Accountant']);
        Shift::query()->create(['company_id' => $this->company->id, 'name' => 'General', 'code' => 'GEN', 'start_time' => '09:00', 'end_time' => '18:00', 'is_default' => true, 'weekly_offs' => [0]]);
        $base = ['company_id' => $this->company->id, 'branch_id' => $branch->id, 'department_id' => $department->id, 'designation_id' => $designation->id, 'gender' => 'male', 'date_of_birth' => '1985-01-01', 'employment_type' => 'full_time', 'joining_date' => '2024-01-01', 'status' => 'active'];
        $this->manager = Employee::query()->create($base + ['employee_code' => 'EMP-M', 'first_name' => 'Maya', 'last_name' => 'Rao', 'mobile' => '9000000010']);
        $this->employee = Employee::query()->create($base + ['employee_code' => 'EMP-E', 'first_name' => 'Ravi', 'last_name' => 'Mehta', 'mobile' => '9000000011', 'reporting_manager_id' => $this->manager->id]);
        $this->admin = User::factory()->create();
        UserScope::query()->create(['user_id' => $this->admin->id, 'company_id' => null]);
        $this->admin->permissions()->attach(Permission::query()->where('module', 'hrms')->pluck('id')->mapWithKeys(fn ($id) => [$id => ['is_granted' => true]])->all());
        $this->manager->update(['user_id' => $this->admin->id]);
        $this->staff = User::factory()->create();
        $this->employee->update(['user_id' => $this->staff->id]);
        $role = Role::query()->where('slug', 'employee')->first();
        $role?->users()->syncWithoutDetaching([$this->staff->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return list<string>
     */
    private function listUris(): array
    {
        $uris = [];

        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if (str_starts_with($route->uri(), 'api/v1/hrms') && in_array('GET', $route->methods(), true) && ! str_contains($route->uri(), '{') && ! str_contains($route->uri(), 'export')) {
                $uris[] = '/'.$route->uri();
            }
        }

        return $uris;
    }

    /**
     * @group slow
     */
    public function test_every_list_endpoint_survives_the_query_strings_the_clients_send(): void
    {
        $variants = ['', '?page=1&per_page=20', '?page=1&per_page=20&search=a', '?mine=1&per_page=20', '?awaiting_me=1&per_page=20', '?status=pending&per_page=20', '?status=approved', '?status=zzz', '?per_page=500&page=9', '?month=2026-12', '?from=2026-12-01&to=2026-12-31', '?year=2026'];
        $failures = [];

        foreach ([['admin', $this->admin], ['staff', $this->staff]] as [$who, $user]) {
            $this->actingAs($user, 'sanctum');

            foreach ($this->listUris() as $uri) {
                foreach ($variants as $query) {
                    Cache::flush();
                    $status = $this->getJson($uri.$query)->getStatusCode();

                    if ($status >= 500) {
                        $failures[] = "{$who} GET {$uri}{$query} -> {$status}";
                    }
                }
            }
        }

        $this->assertSame([], $failures, implode("\n", array_slice($failures, 0, 40)));
    }

    private function ok(TestResponse $response, string $what, array $allowed = [200, 201]): TestResponse
    {
        $this->assertContains($response->getStatusCode(), $allowed, "{$what} returned {$response->getStatusCode()}: ".substr($response->getContent(), 0, 400));

        return $response;
    }

    private function lenient(TestResponse $response, string $what): TestResponse
    {
        $this->assertLessThan(500, $response->getStatusCode(), "{$what} crashed: ".substr($response->getContent(), 0, 600));

        return $response;
    }

    public function test_an_employee_without_company_scope_sees_their_own_companys_reference_data(): void
    {
        $this->actingAs($this->admin, 'sanctum');
        $type = $this->ok($this->postJson('/api/v1/hrms/leave-types', ['company_id' => $this->company->id, 'name' => 'Casual', 'code' => 'CL', 'days_per_year' => 12, 'accrual_type' => 'yearly', 'is_paid' => true, 'is_active' => true]), 'leave type')->json('data.id');
        $other = Company::query()->create(['name' => 'Company B', 'code' => 'BBB']);
        LeaveType::query()->create(['company_id' => $other->id, 'name' => 'Other co leave', 'code' => 'OC', 'is_paid' => true, 'days_per_year' => 5, 'accrual_type' => 'yearly', 'is_active' => true]);

        foreach (['hrms.leave-types.view', 'hrms.shifts.view'] as $code) {
            $this->staff->permissions()->attach(Permission::query()->where('code', $code)->firstOrFail(), ['is_granted' => true]);
        }

        $this->actingAs($this->staff, 'sanctum');
        $response = $this->ok($this->getJson('/api/v1/hrms/leave-types?is_active=1&per_page=100'), 'staff leave types');
        $this->assertSame([$type], collect($response->json('data'))->pluck('id')->all());
        $this->ok($this->getJson('/api/v1/hrms/shifts?per_page=100'), 'staff shifts');
        $this->assertNotEmpty($this->getJson('/api/v1/hrms/shifts?per_page=100')->json('data'));
    }

    public function test_mobile_employee_create_attendance_and_correction_payloads(): void
    {
        $this->actingAs($this->admin, 'sanctum');
        $this->ok($this->postJson('/api/v1/hrms/employees', [
            'first_name' => 'Nina', 'last_name' => 'Shah', 'gender' => 'female', 'date_of_birth' => '1990-05-05', 'mobile' => '9000000099', 'company_id' => $this->company->id,
            'branch_id' => Branch::query()->value('id'), 'department_id' => Department::query()->value('id'), 'designation_id' => Designation::query()->value('id'), 'employment_type' => 'full_time', 'joining_date' => '2026-12-01',
        ]), 'create employee');

        $this->actingAs($this->staff, 'sanctum');
        $this->ok($this->getJson('/api/v1/hrms/attendance/today'), 'today');
        $this->ok($this->postJson('/api/v1/hrms/attendance/check-in'), 'check-in');
        Carbon::setTestNow('2026-12-09 18:05:00');
        $this->ok($this->postJson('/api/v1/hrms/attendance/check-out'), 'check-out');
        $this->ok($this->postJson('/api/v1/hrms/attendance-corrections', ['attendance_date' => '2026-12-08', 'requested_check_in' => '2026-12-08 09:00', 'requested_check_out' => '2026-12-08 18:00', 'reason' => 'Forgot to punch'])->assertJsonPath('data.status', 'pending'), 'correction');
        $id = AttendanceCorrection::query()->value('id');
        $this->actingAs($this->admin, 'sanctum');
        $this->ok($this->postJson("/api/v1/hrms/attendance-corrections/{$id}/approve", []), 'approve correction');
        $this->ok($this->getJson('/api/v1/hrms/attendance/summary?month=2026-12&per_page=50'), 'summary');
        $this->ok($this->get('/api/v1/hrms/attendance/export?from=2026-12-01'), 'attendance export');
    }

    public function test_mobile_leave_and_expense_payloads(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin, 'sanctum');
        $type = $this->ok($this->postJson('/api/v1/hrms/leave-types', ['company_id' => $this->company->id, 'name' => 'Casual', 'code' => 'CL', 'days_per_year' => 12, 'accrual_type' => 'yearly', 'is_paid' => true, 'allow_half_day' => false]), 'leave type')->json('data.id');
        LeaveTransaction::query()->create(['employee_id' => $this->employee->id, 'leave_type_id' => $type, 'year' => 2026, 'type' => 'allocation', 'days' => 10, 'period' => 'alloc-2026']);
        $category = $this->ok($this->postJson('/api/v1/hrms/expense-categories', ['company_id' => $this->company->id, 'name' => 'Travel', 'code' => 'TRAVEL', 'requires_receipt' => true, 'is_active' => true]), 'expense category')->json('data.id');

        $this->actingAs($this->staff, 'sanctum');
        $this->ok($this->getJson('/api/v1/hrms/leave-balances?year=2026'), 'balances');
        $application = $this->ok($this->postJson('/api/v1/hrms/leave-applications', ['leave_type_id' => $type, 'from_date' => '2026-12-16', 'reason' => 'Family function']), 'apply leave')->json('data.id');
        $this->ok($this->post("/api/v1/hrms/leave-applications/{$application}/attachments", ['file' => UploadedFile::fake()->image('note.jpg')], ['Accept' => 'application/json']), 'leave attachment');
        $this->ok($this->getJson('/api/v1/hrms/leave-applications?mine=1&per_page=20'), 'my leave');

        $this->actingAs($this->admin, 'sanctum');
        $this->ok($this->getJson('/api/v1/hrms/leave-applications?awaiting_me=1&per_page=20'), 'awaiting leave');
        $this->lenient($this->postJson("/api/v1/hrms/leave-applications/{$application}/approve", []), 'approve leave');
        $this->ok($this->getJson('/api/v1/hrms/leave-applications/calendar?month=2026-12'), 'leave calendar');

        $this->actingAs($this->staff, 'sanctum');
        $expense = $this->ok($this->postJson('/api/v1/hrms/expenses', ['category_id' => $category, 'expense_date' => '2026-12-08', 'amount' => 450.5, 'description' => 'Taxi to client']), 'create expense')->json('data.id');
        $this->ok($this->post("/api/v1/hrms/expenses/{$expense}/receipts", ['file' => UploadedFile::fake()->image('r.jpg')], ['Accept' => 'application/json']), 'receipt');
        $this->ok($this->postJson("/api/v1/hrms/expenses/{$expense}/submit", []), 'submit expense');
        $this->actingAs($this->admin, 'sanctum');
        $this->ok($this->getJson('/api/v1/hrms/expenses?awaiting_me=1&per_page=20'), 'awaiting expenses');
        $this->lenient($this->postJson("/api/v1/hrms/expenses/{$expense}/approve", []), 'approve expense');
        $this->lenient($this->postJson("/api/v1/hrms/expenses/{$expense}/pay", ['paid_on' => '2026-12-09', 'method' => 'bank_transfer']), 'pay expense');
    }

    public function test_mobile_performance_training_separation_and_settings_payloads(): void
    {
        $this->actingAs($this->staff, 'sanctum');
        $goal = $this->ok($this->postJson('/api/v1/hrms/goals', ['title' => 'Close books faster', 'weight' => 20, 'due_date' => '2026-12-31']), 'goal')->json('data.id');
        $this->actingAs($this->admin, 'sanctum');
        $this->ok($this->postJson("/api/v1/hrms/goals/{$goal}/approve", []), 'approve goal');
        $this->actingAs($this->staff, 'sanctum');
        $this->ok($this->postJson("/api/v1/hrms/goals/{$goal}/progress", ['progress' => 40]), 'goal progress');
        $this->actingAs($this->admin, 'sanctum');
        $this->ok($this->postJson('/api/v1/hrms/feedback', ['employee_id' => $this->employee->id, 'type' => 'praise', 'message' => 'Great work']), 'feedback');

        $category = $this->ok($this->postJson('/api/v1/hrms/training-categories', ['company_id' => $this->company->id, 'name' => 'Tech', 'code' => 'TECH', 'is_active' => true]), 'training category')->json('data.id');
        $program = $this->ok($this->postJson('/api/v1/hrms/training-programs', ['company_id' => $this->company->id, 'category_id' => $category, 'title' => 'Excel', 'mode' => 'classroom', 'start_date' => '2026-12-20', 'end_date' => '2026-12-21', 'capacity' => 10, 'is_mandatory' => false, 'issues_certificate' => true]), 'program')->json('data.id');
        $this->ok($this->postJson("/api/v1/hrms/training-programs/{$program}/publish", []), 'publish');
        $this->actingAs($this->staff, 'sanctum');
        $this->ok($this->postJson('/api/v1/hrms/training-enrollments', ['program_id' => $program]), 'enroll me');
        $this->ok($this->getJson('/api/v1/hrms/training-enrollments?mine=1&per_page=20'), 'my training');

        $separation = $this->ok($this->postJson('/api/v1/hrms/separations', ['reason' => 'Relocating', 'requested_last_day' => '2026-12-31']), 'resign')->json('data.id');
        $this->actingAs($this->admin, 'sanctum');
        $this->ok($this->postJson("/api/v1/hrms/separations/{$separation}/approve", ['approved_last_day' => '2026-12-31']), 'approve separation');
        $this->ok($this->postJson("/api/v1/hrms/separations/{$separation}/clear", ['department' => 'it']), 'clear');
        $this->ok($this->postJson("/api/v1/hrms/separations/{$separation}/assets", ['name' => 'Laptop', 'asset_tag' => 'L-1']), 'asset');
        $this->ok($this->postJson("/api/v1/hrms/separations/{$separation}/exit-interview", ['conducted_on' => '2026-12-09', 'primary_reason' => 'Relocation', 'would_rehire' => true]), 'exit interview');
        $this->lenient($this->postJson("/api/v1/hrms/separations/{$separation}/calculate", []), 'calculate settlement');
        $this->ok($this->getJson("/api/v1/hrms/separations/{$separation}"), 'separation detail');

        $this->ok($this->putJson('/api/v1/hrms/settings', ['values' => ['separation.notice_days' => 45, 'notifications.email_enabled' => false]]), 'settings');
        $this->ok($this->putJson('/api/v1/hrms/settings/sequences/employee', ['prefix' => 'AP-', 'padding' => 5, 'next_number' => 100]), 'sequence');
        $this->ok($this->getJson('/api/v1/hrms/reports'), 'report catalog');
    }

    public function test_every_report_runs_with_data(): void
    {
        $this->actingAs($this->admin, 'sanctum');
        $keys = collect($this->getJson('/api/v1/hrms/reports')->json('data'))->pluck('key');
        $this->assertNotEmpty($keys);

        foreach ($keys as $key) {
            $this->ok($this->getJson("/api/v1/hrms/reports/{$key}?page=1&per_page=20"), "report {$key}");
            Cache::flush();
        }
    }

    public function test_recruitment_shift_payroll_and_document_payloads(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin, 'sanctum');
        $payload = ['company_id' => $this->company->id, 'department_id' => Department::query()->value('id'), 'designation_id' => Designation::query()->value('id'), 'title' => 'Accountant', 'vacancies' => 2, 'employment_type' => 'full_time'];
        $requisition = $this->ok($this->postJson('/api/v1/hrms/recruitment/requisitions', $payload), 'requisition')->json('data.id');
        $this->ok($this->postJson("/api/v1/hrms/recruitment/requisitions/{$requisition}/submit", []), 'submit requisition');
        $this->lenient($this->postJson("/api/v1/hrms/recruitment/requisitions/{$requisition}/approve", []), 'approve requisition');
        $candidate = $this->lenient($this->postJson('/api/v1/hrms/candidates', ['requisition_id' => $requisition, 'first_name' => 'Asha', 'last_name' => 'Iyer', 'email' => 'asha@example.com', 'mobile' => '9000000077']), 'candidate')->json('data.id');

        if ($candidate) {
            $this->lenient($this->postJson("/api/v1/hrms/candidates/{$candidate}/status", ['status' => 'shortlisted']), 'candidate status');
            $this->lenient($this->postJson("/api/v1/hrms/candidates/{$candidate}/interviews", ['round_name' => 'HR', 'mode' => 'video', 'scheduled_at' => '2026-12-20 11:00', 'duration_minutes' => 45]), 'interview');
        }

        $this->ok($this->get('/api/v1/hrms/candidates/export'), 'candidate export');
        $this->ok($this->getJson('/api/v1/hrms/recruitment/interviews?mine=1&per_page=20'), 'interviews mine');

        $second = $this->ok($this->postJson('/api/v1/hrms/shifts', ['company_id' => $this->company->id, 'name' => 'Night', 'code' => 'NGT', 'start_time' => '21:00', 'end_time' => '06:00', 'grace_minutes' => 10, 'is_default' => false, 'is_active' => true]), 'shift')->json('data.id');
        $this->actingAs($this->staff, 'sanctum');
        $request = $this->ok($this->postJson('/api/v1/hrms/shift-requests', ['to_shift_id' => $second, 'effective_from' => '2026-12-15', 'reason' => 'Need night shift']), 'shift request')->json('data.id');
        $this->ok($this->getJson('/api/v1/hrms/shift-calendar?mine=1'), 'my shift calendar');
        $this->actingAs($this->admin, 'sanctum');
        $this->lenient($this->postJson("/api/v1/hrms/shift-requests/{$request}/approve", []), 'approve shift');

        $run = $this->ok($this->postJson('/api/v1/hrms/payroll-runs', ['company_id' => $this->company->id, 'period' => '2026-11']), 'payroll run')->json('data.id');
        $this->lenient($this->postJson("/api/v1/hrms/payroll-runs/{$run}/calculate", []), 'calculate payroll');
        $this->ok($this->postJson('/api/v1/hrms/salary-advances', ['employee_id' => $this->employee->id, 'amount' => 5000, 'monthly_installment' => 1000, 'recovery_from' => '2026-12-31']), 'advance');

        $this->actingAs($this->staff, 'sanctum');
        $document = $this->ok($this->post("/api/v1/hrms/employees/{$this->employee->id}/documents", ['category' => 'identity-proof', 'title' => 'Passport scan', 'expiry_date' => '2030-01-01', 'file' => UploadedFile::fake()->image('id.jpg')], ['Accept' => 'application/json']), 'document upload');
        $this->ok($this->getJson('/api/v1/hrms/documents?mine=1&per_page=20'), 'my documents');
        $documentId = $document->json('data.id');
        $this->actingAs($this->admin, 'sanctum');
        $this->ok($this->postJson("/api/v1/hrms/documents/{$documentId}/verify", []), 'verify document');
    }
}
