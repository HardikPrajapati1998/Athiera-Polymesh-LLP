<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\UserScope;
use App\Modules\HRMS\Support\Masker;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HrmsEmployeeTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/hrms';

    private Company $company;

    private Branch $branch;

    private Department $department;

    private Designation $designation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
        [$this->company, $this->branch, $this->department, $this->designation] = $this->organization('ALP');
    }

    public function test_employee_is_created_with_generated_ids_sections_history_and_audit_without_sensitive_data(): void
    {
        $admin = $this->superAdmin();
        $payload = $this->payload([
            'pan_number' => 'abcde1234f',
            'aadhaar_number' => '1234 5678 9012',
            'bank' => $this->bank(),
            'addresses' => ['current' => ['line' => '1 Mill Road', 'city' => 'Surat']],
            'emergency_contacts' => [['name' => 'Asha', 'relationship' => 'Spouse', 'mobile' => '9876543210']],
            'education' => [['qualification' => 'B.Com', 'institution' => 'VNSGU', 'passing_year' => 2015]],
            'experiences' => [['previous_company' => 'Acme', 'previous_salary' => 450000]],
        ]);

        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/employees', $payload)
            ->assertCreated()
            ->assertJsonPath('data.employee_code', 'EMP-00001')
            ->assertJsonPath('data.identity.pan_number', 'ABCDE1234F')
            ->assertJsonPath('data.identity.aadhaar_number', '123456789012')
            ->assertJsonPath('data.bank.ifsc_code', 'HDFC0001234')
            ->assertJsonPath('data.addresses.current.city', 'Surat')
            ->assertJsonPath('data.emergency_contacts.0.name', 'Asha')
            ->assertJsonPath('data.experiences.0.previous_salary', '450000.00');

        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/employees', $this->payload(['first_name' => 'Meera', 'email' => 'meera@example.com', 'mobile' => '9000000002']))
            ->assertCreated()->assertJsonPath('data.employee_code', 'EMP-00002');

        $employee = Employee::query()->where('employee_code', 'EMP-00001')->firstOrFail();
        $this->assertDatabaseHas('hrms_employment_history', ['employee_id' => $employee->id, 'change_type' => 'joined']);
        $audit = json_encode(DB::table('audit_logs')->where('action', 'hrms.employee.created')->first());
        $this->assertStringNotContainsString('ABCDE1234F', $audit);
        $this->assertStringNotContainsString('123456789012', $audit);
    }

    public function test_identity_and_bank_numbers_are_encrypted_at_rest(): void
    {
        $this->actingAs($this->superAdmin(), 'sanctum')->postJson(self::BASE.'/employees', $this->payload(['pan_number' => 'ABCDE1234F', 'bank' => $this->bank()]))->assertCreated();

        $row = DB::table('hrms_employees')->first();
        $this->assertStringNotContainsString('ABCDE1234F', $row->pan_number);
        $this->assertNotNull($row->pan_hash);
        $this->assertStringNotContainsString('123456789012', DB::table('hrms_employee_bank_details')->value('account_number'));
    }

    public function test_validation_rejects_inconsistent_or_malformed_data(): void
    {
        $admin = $this->superAdmin();
        [, $otherBranch] = $this->organization('BET');

        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/employees', $this->payload(['branch_id' => $otherBranch->id]))->assertUnprocessable()->assertJsonValidationErrors('branch_id');
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/employees', $this->payload(['pan_number' => 'BAD']))->assertUnprocessable()->assertJsonValidationErrors('pan_number');
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/employees', $this->payload(['bank' => $this->bank(['ifsc_code' => 'XX'])]))->assertUnprocessable()->assertJsonValidationErrors('bank.ifsc_code');
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/employees', $this->payload(['date_of_birth' => now()->subYears(5)->toDateString()]))->assertUnprocessable()->assertJsonValidationErrors('date_of_birth');
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/employees', $this->payload(['gender' => 'robot']))->assertUnprocessable()->assertJsonValidationErrors('gender');

        $operations = Department::query()->create(['company_id' => $this->company->id, 'name' => 'Ops', 'code' => 'OPS']);
        $operator = Designation::query()->create(['company_id' => $this->company->id, 'department_id' => $operations->id, 'name' => 'Operator']);
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/employees', $this->payload(['designation_id' => $operator->id]))->assertUnprocessable()->assertJsonValidationErrors('designation_id');
    }

    public function test_duplicate_employee_records_are_rejected(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/employees', $this->payload(['pan_number' => 'ABCDE1234F', 'aadhaar_number' => '123456789012']))->assertCreated();

        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/employees', $this->payload(['first_name' => 'Other', 'email' => 'dup@example.com']))->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/employees', $this->payload(['email' => 'new@example.com']))->assertUnprocessable()->assertJsonValidationErrors('first_name');
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/employees', $this->payload(['first_name' => 'Other', 'email' => 'x@example.com', 'pan_number' => 'ABCDE1234F']))->assertUnprocessable()->assertJsonValidationErrors('pan_number');
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/employees', $this->payload(['first_name' => 'Other', 'email' => 'y@example.com', 'aadhaar_number' => '1234-5678-9012']))->assertUnprocessable()->assertJsonValidationErrors('aadhaar_number');
        $this->assertSame(1, Employee::query()->count());
    }

    public function test_bank_and_identity_are_hidden_without_dedicated_permissions(): void
    {
        $employee = $this->employee(['pan_number' => 'ABCDE1234F']);
        $employee->bankDetail()->create($this->bank());
        $viewer = $this->userWith(['hrms.employees.view', 'hrms.employees.update']);
        UserScope::query()->create(['user_id' => $viewer->id, 'company_id' => $this->company->id]);

        $this->actingAs($viewer, 'sanctum')->getJson(self::BASE."/employees/{$employee->id}")
            ->assertOk()
            ->assertJsonPath('data.bank', null)->assertJsonPath('data.bank_restricted', true)
            ->assertJsonPath('data.identity.pan_number', 'XXXXXX234F')->assertJsonPath('data.identity.restricted', true);
        $this->actingAs($viewer, 'sanctum')->putJson(self::BASE."/employees/{$employee->id}", ['bank' => $this->bank()])->assertUnprocessable()->assertJsonValidationErrors('bank');
        $this->actingAs($viewer, 'sanctum')->putJson(self::BASE."/employees/{$employee->id}", ['pan_number' => 'ZZZZZ9999Z'])->assertUnprocessable()->assertJsonValidationErrors('pan_number');
        $this->actingAs($viewer, 'sanctum')->putJson(self::BASE."/employees/{$employee->id}", ['experiences' => [['previous_company' => 'X', 'previous_salary' => 10]]])->assertUnprocessable();

        $privileged = $this->userWith(['hrms.employees.view', 'hrms.employees.view-bank', 'hrms.employees.view-identity']);
        UserScope::query()->create(['user_id' => $privileged->id, 'company_id' => $this->company->id]);
        $this->actingAs($privileged, 'sanctum')->getJson(self::BASE."/employees/{$employee->id}")
            ->assertJsonPath('data.bank.account_number', '123456789012')->assertJsonPath('data.identity.pan_number', 'ABCDE1234F');
    }

    public function test_employees_only_see_their_own_record_and_cannot_list_everyone(): void
    {
        $me = $this->employee(['first_name' => 'Self', 'email' => 'self@example.com']);
        $other = $this->employee(['first_name' => 'Other', 'email' => 'other@example.com', 'last_name' => 'Person']);
        $user = $this->userWith(['hrms.profile.view', 'hrms.documents.view']);
        $me->forceFill(['user_id' => $user->id])->save();

        $this->actingAs($user, 'sanctum')->getJson(self::BASE.'/employees/me')->assertOk()->assertJsonPath('data.first_name', 'Self');
        $this->actingAs($user, 'sanctum')->getJson(self::BASE."/employees/{$me->id}")->assertOk();
        $this->actingAs($user, 'sanctum')->getJson(self::BASE."/employees/{$other->id}")->assertForbidden();
        $this->actingAs($user, 'sanctum')->getJson(self::BASE.'/employees')->assertForbidden();
        $this->actingAs($user, 'sanctum')->putJson(self::BASE."/employees/{$me->id}", ['first_name' => 'Hacked'])->assertForbidden();
    }

    public function test_managers_see_their_reporting_tree_but_cannot_edit_or_see_others(): void
    {
        $manager = $this->employee(['first_name' => 'Boss', 'email' => 'boss@example.com']);
        $report = $this->employee(['first_name' => 'Direct', 'email' => 'direct@example.com', 'reporting_manager_id' => $manager->id]);
        $indirect = $this->employee(['first_name' => 'Indirect', 'email' => 'indirect@example.com', 'reporting_manager_id' => $report->id]);
        $stranger = $this->employee(['first_name' => 'Stranger', 'email' => 'stranger@example.com']);
        $user = $this->userWith(['hrms.employees.view', 'hrms.employees.update']);
        $manager->forceFill(['user_id' => $user->id])->save();

        $names = collect($this->actingAs($user, 'sanctum')->getJson(self::BASE.'/employees')->assertOk()->json('data'))->pluck('first_name')->sort()->values()->all();
        $this->assertSame(['Boss', 'Direct', 'Indirect'], $names);
        $this->actingAs($user, 'sanctum')->getJson(self::BASE."/employees/{$indirect->id}")->assertOk();
        $this->actingAs($user, 'sanctum')->getJson(self::BASE."/employees/{$stranger->id}")->assertForbidden();
        $this->actingAs($user, 'sanctum')->putJson(self::BASE."/employees/{$report->id}", ['work_location' => 'Plant'])->assertForbidden();
    }

    public function test_hr_scope_limits_employee_visibility_and_creation(): void
    {
        [$beta, $betaBranch, $betaDepartment, $betaDesignation] = $this->organization('BET');
        $mine = $this->employee();
        $theirs = $this->employee(['first_name' => 'Beta', 'email' => 'beta@example.com', 'company_id' => $beta->id, 'branch_id' => $betaBranch->id, 'department_id' => $betaDepartment->id, 'designation_id' => $betaDesignation->id]);
        $hr = $this->userWith(['hrms.employees.view', 'hrms.employees.create', 'hrms.employees.update', 'hrms.employees.delete']);
        UserScope::query()->create(['user_id' => $hr->id, 'company_id' => $this->company->id]);

        $this->actingAs($hr, 'sanctum')->getJson(self::BASE.'/employees')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->actingAs($hr, 'sanctum')->getJson(self::BASE."/employees/{$theirs->id}")->assertForbidden();
        $this->actingAs($hr, 'sanctum')->deleteJson(self::BASE."/employees/{$theirs->id}")->assertForbidden();
        $this->actingAs($hr, 'sanctum')->postJson(self::BASE.'/employees', $this->payload(['company_id' => $beta->id, 'branch_id' => $betaBranch->id, 'department_id' => $betaDepartment->id, 'designation_id' => $betaDesignation->id, 'first_name' => 'New', 'email' => 'new@example.com']))->assertForbidden();
    }

    public function test_transfers_are_recorded_in_history_and_status_change_locks_the_login(): void
    {
        $admin = $this->superAdmin();
        $employee = $this->employee();
        $login = User::factory()->create(['email' => 'emp@example.com']);
        $employee->forceFill(['user_id' => $login->id])->save();
        $newBranch = Branch::query()->create(['company_id' => $this->company->id, 'name' => 'Plant 2', 'code' => 'P2']);

        $this->actingAs($admin, 'sanctum')->putJson(self::BASE."/employees/{$employee->id}", ['branch_id' => $newBranch->id, 'effective_date' => '2026-12-01', 'change_reason' => 'Plant move'])->assertOk()->assertJsonPath('data.branch_id', $newBranch->id);
        $this->assertDatabaseHas('hrms_employment_history', ['employee_id' => $employee->id, 'change_type' => 'transfer', 'reason' => 'Plant move']);

        $this->actingAs($admin, 'sanctum')->putJson(self::BASE."/employees/{$employee->id}", ['status' => 'separated'])->assertOk();
        $this->assertDatabaseHas('hrms_employment_history', ['employee_id' => $employee->id, 'change_type' => 'status_change']);
        $this->assertFalse($login->fresh()->is_active);
        $this->actingAs($admin, 'sanctum')->getJson(self::BASE."/employees/{$employee->id}/history")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_reporting_loops_and_deleting_managers_with_reports_are_blocked(): void
    {
        $admin = $this->superAdmin();
        $boss = $this->employee(['first_name' => 'Boss', 'email' => 'boss@example.com']);
        $worker = $this->employee(['first_name' => 'Worker', 'email' => 'worker@example.com', 'reporting_manager_id' => $boss->id]);

        $this->actingAs($admin, 'sanctum')->putJson(self::BASE."/employees/{$boss->id}", ['reporting_manager_id' => $worker->id])->assertUnprocessable()->assertJsonValidationErrors('reporting_manager_id');
        $this->actingAs($admin, 'sanctum')->putJson(self::BASE."/employees/{$boss->id}", ['reporting_manager_id' => $boss->id])->assertUnprocessable();
        $this->actingAs($admin, 'sanctum')->deleteJson(self::BASE."/employees/{$boss->id}")->assertUnprocessable();
        $this->actingAs($admin, 'sanctum')->deleteJson(self::BASE."/employees/{$worker->id}")->assertOk();
        $this->assertSoftDeleted('hrms_employees', ['id' => $worker->id]);
    }

    public function test_list_filters_search_and_department_head_assignment(): void
    {
        $admin = $this->superAdmin();
        $head = $this->employee(['first_name' => 'Aarav', 'email' => 'aarav@example.com']);
        $this->employee(['first_name' => 'Zoya', 'email' => 'zoya@example.com', 'status' => 'inactive']);

        $this->actingAs($admin, 'sanctum')->getJson(self::BASE.'/employees?search=aar')->assertJsonCount(1, 'data');
        $this->actingAs($admin, 'sanctum')->getJson(self::BASE.'/employees?status=inactive')->assertJsonCount(1, 'data')->assertJsonPath('data.0.first_name', 'Zoya');
        $this->actingAs($admin, 'sanctum')->getJson(self::BASE.'/employees?department_id='.$this->department->id)->assertJsonCount(2, 'data');
        $this->actingAs($admin, 'sanctum')->putJson(self::BASE."/departments/{$this->department->id}", ['head_employee_id' => $head->id])->assertOk()->assertJsonPath('data.head.employee_code', $head->employee_code);

        $manager = $this->userWith(['hrms.employees.view']);
        $head->forceFill(['user_id' => $manager->id])->save();
        $names = collect($this->actingAs($manager, 'sanctum')->getJson(self::BASE.'/employees')->json('data'))->pluck('first_name')->sort()->values()->all();
        $this->assertSame(['Aarav', 'Zoya'], $names, 'Department heads see their department.');
    }

    public function test_export_streams_csv_and_xlsx_without_sensitive_columns_and_neutralises_formulas(): void
    {
        $this->employee(['first_name' => '=HYPERLINK("x")', 'email' => 'f@example.com', 'pan_number' => 'ABCDE1234F']);
        $admin = $this->superAdmin();

        $csv = $this->actingAs($admin, 'sanctum')->get(self::BASE.'/employees/export?format=csv');
        $csv->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $content = $csv->streamedContent();
        $this->assertStringContainsString('T-0', $content);
        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringNotContainsString('ABCDE1234F', $content);

        $xlsx = $this->actingAs($admin, 'sanctum')->get(self::BASE.'/employees/export');
        $xlsx->assertOk();
        $this->assertStringStartsWith('PK', $xlsx->streamedContent());

        $this->actingAs($this->userWith(['hrms.employees.view']), 'sanctum')->getJson(self::BASE.'/employees/export')->assertForbidden();
    }

    public function test_bulk_status_changes_respect_scope_and_permission(): void
    {
        [$beta, $betaBranch, $betaDepartment, $betaDesignation] = $this->organization('BET');
        $mine = $this->employee();
        $theirs = $this->employee(['first_name' => 'Beta', 'email' => 'beta@example.com', 'company_id' => $beta->id, 'branch_id' => $betaBranch->id, 'department_id' => $betaDepartment->id, 'designation_id' => $betaDesignation->id]);
        $hr = $this->userWith(['hrms.employees.view', 'hrms.employees.update', 'hrms.employees.bulk-action']);
        UserScope::query()->create(['user_id' => $hr->id, 'company_id' => $this->company->id]);

        $this->actingAs($hr, 'sanctum')->postJson(self::BASE.'/employees/bulk', ['action' => 'deactivate', 'ids' => [$mine->id, $theirs->id]])->assertOk()->assertJsonPath('updated', 1);
        $this->assertSame('inactive', $mine->fresh()->status);
        $this->assertSame('active', $theirs->fresh()->status);
        $this->actingAs($this->userWith(['hrms.employees.update']), 'sanctum')->postJson(self::BASE.'/employees/bulk', ['action' => 'deactivate', 'ids' => [$mine->id]])->assertForbidden();
    }

    public function test_create_login_provisions_a_linked_user_once(): void
    {
        $admin = $this->superAdmin();
        $employee = $this->employee(['email' => 'new.hire@example.com']);

        $response = $this->actingAs($admin, 'sanctum')->postJson(self::BASE."/employees/{$employee->id}/create-login")->assertCreated();
        $user = User::query()->where('email', 'new.hire@example.com')->firstOrFail();
        $this->assertSame($user->id, $employee->fresh()->user_id);
        $this->assertSame($employee->employee_code, $user->employee_id);
        $this->assertTrue($user->roles()->where('slug', 'employee')->exists());
        $this->assertArrayNotHasKey('password', $response->json('data'));

        $this->actingAs($admin, 'sanctum')->postJson(self::BASE."/employees/{$employee->id}/create-login")->assertUnprocessable();
        $noEmail = $this->employee(['first_name' => 'Noemail', 'email' => null]);
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE."/employees/{$noEmail->id}/create-login")->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->actingAs($this->userWith(['hrms.employees.update']), 'sanctum')->postJson(self::BASE."/employees/{$noEmail->id}/create-login")->assertForbidden();
    }

    public function test_documents_are_validated_and_protected_by_view_and_download_permissions(): void
    {
        Storage::fake('local');
        $admin = $this->superAdmin();
        $employee = $this->employee();
        $accept = ['Accept' => 'application/json'];

        $this->actingAs($admin, 'sanctum')->post(self::BASE."/employees/{$employee->id}/documents", ['category' => 'resume', 'file' => UploadedFile::fake()->create('cv.php', 5, 'application/x-php')], $accept)->assertUnprocessable();
        $this->actingAs($admin, 'sanctum')->post(self::BASE."/employees/{$employee->id}/documents", ['category' => 'bogus', 'file' => UploadedFile::fake()->create('cv.pdf', 5, 'application/pdf')], $accept)->assertUnprocessable();
        $id = $this->actingAs($admin, 'sanctum')->post(self::BASE."/employees/{$employee->id}/documents", ['category' => 'resume', 'file' => UploadedFile::fake()->create('cv.pdf', 5, 'application/pdf')], $accept)->assertCreated()->json('data.id');

        $this->actingAs($admin, 'sanctum')->getJson(self::BASE."/employees/{$employee->id}/documents")->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($admin, 'sanctum')->get(self::BASE."/employees/{$employee->id}/documents/{$id}")->assertOk();

        $viewer = $this->userWith(['hrms.employees.view', 'hrms.documents.view']);
        UserScope::query()->create(['user_id' => $viewer->id, 'company_id' => $this->company->id]);
        $this->actingAs($viewer, 'sanctum')->getJson(self::BASE."/employees/{$employee->id}/documents")->assertOk();
        $this->actingAs($viewer, 'sanctum')->get(self::BASE."/employees/{$employee->id}/documents/{$id}", $accept)->assertForbidden();
        $this->actingAs($viewer, 'sanctum')->deleteJson(self::BASE."/employees/{$employee->id}/documents/{$id}")->assertForbidden();
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson(self::BASE."/employees/{$employee->id}/documents")->assertForbidden();
        $this->actingAs($admin, 'sanctum')->deleteJson(self::BASE."/employees/{$employee->id}/documents/{$id}")->assertOk();
    }

    public function test_photo_upload_validates_images_and_hierarchy_lists_scoped_employees(): void
    {
        Storage::fake('local');
        $admin = $this->superAdmin();
        $employee = $this->employee();
        $boss = $this->employee(['first_name' => 'Boss', 'email' => 'boss@example.com']);
        $employee->forceFill(['reporting_manager_id' => $boss->id])->save();
        $accept = ['Accept' => 'application/json'];

        $this->actingAs($admin, 'sanctum')->post(self::BASE."/employees/{$employee->id}/photo", ['photo' => UploadedFile::fake()->create('p.svg', 4, 'image/svg+xml')], $accept)->assertUnprocessable();
        $this->actingAs($admin, 'sanctum')->post(self::BASE."/employees/{$employee->id}/photo", ['photo' => UploadedFile::fake()->image('p.jpg', 100, 100)], $accept)->assertOk()->assertJsonPath('data.photo_url', route('api.v1.hrms.employees.photo', $employee));
        $this->actingAs($admin, 'sanctum')->get(self::BASE."/employees/{$employee->id}/photo")->assertOk();

        $tree = $this->actingAs($admin, 'sanctum')->getJson(self::BASE.'/employees/hierarchy')->assertOk()->json('data');
        $this->assertSame($boss->id, collect($tree)->firstWhere('id', $employee->id)['manager_id']);
    }

    /**
     * @return array{0: Company, 1: Branch, 2: Department, 3: Designation}
     */
    private function organization(string $code): array
    {
        $company = Company::query()->create(['name' => "Company {$code}", 'code' => $code]);
        $branch = Branch::query()->create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'HQ']);
        $department = Department::query()->create(['company_id' => $company->id, 'name' => 'Finance', 'code' => 'FIN']);
        $designation = Designation::query()->create(['company_id' => $company->id, 'department_id' => $department->id, 'name' => 'Accountant']);

        return [$company, $branch, $department, $designation];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Rahul', 'last_name' => 'Shah', 'gender' => 'male', 'date_of_birth' => '1990-04-12', 'mobile' => '9000000001', 'email' => 'dup@example.com',
            'company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'department_id' => $this->department->id, 'designation_id' => $this->designation->id,
            'employment_type' => 'full_time', 'joining_date' => '2024-01-15',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function bank(array $overrides = []): array
    {
        return array_merge(['bank_name' => 'HDFC', 'account_holder_name' => 'Rahul Shah', 'account_number' => '123456789012', 'ifsc_code' => 'HDFC0001234'], $overrides);
    }

    /**
     * Inserts an employee directly (bypassing the API) with unique defaults.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function employee(array $overrides = []): Employee
    {
        static $sequence = 0;
        $sequence++;
        $data = array_merge($this->payload([
            'email' => "emp{$sequence}@example.com",
            'mobile' => '90000'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT),
            'first_name' => 'Emp'.$sequence,
            'last_name' => 'Tester',
        ]), $overrides);
        $data['employee_code'] = 'T-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
        $data['status'] ??= 'active';
        $pan = $data['pan_number'] ?? null;
        unset($data['pan_number']);
        $employee = Employee::query()->create($data);

        if ($pan !== null) {
            $employee->forceFill(['pan_number' => $pan, 'pan_hash' => Masker::fingerprint($pan)])->save();
        }

        return $employee;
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
    private function userWith(array $codes): User
    {
        $user = User::factory()->create();

        foreach ($codes as $code) {
            $user->permissions()->attach(Permission::query()->where('code', $code)->firstOrFail(), ['is_granted' => true]);
        }

        return $user;
    }
}
