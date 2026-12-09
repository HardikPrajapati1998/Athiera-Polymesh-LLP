<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\UserScope;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HrmsOrganizationTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/hrms';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
    }

    public function test_seeder_registers_hrms_modules_permissions_and_default_role_grants(): void
    {
        $this->assertDatabaseHas('modules', ['code' => 'hrms']);
        $this->assertDatabaseHas('modules', ['code' => 'hrms.organization']);
        $this->assertDatabaseHas('permissions', ['code' => 'hrms.companies.create']);
        $this->assertDatabaseHas('permissions', ['code' => 'hrms.payroll.process']);

        $hrManager = Role::query()->where('slug', 'hr-manager')->firstOrFail();
        $granted = $hrManager->permissions()->pluck('code');
        $this->assertTrue($granted->contains('hrms.employees.update'));
        $this->assertFalse($granted->contains('hrms.employees.delete'));
        $this->assertFalse($granted->contains('hrms.payroll.process'));

        $superAdmin = Role::query()->where('slug', 'erp-super-admin')->firstOrFail();
        $this->assertTrue($superAdmin->permissions()->where('code', 'hrms.payroll.process')->exists());

        $this->seed(HrmsAccessSeeder::class);
        $this->assertSame(1, Permission::query()->where('code', 'hrms.companies.view')->count());
    }

    public function test_super_admin_creates_updates_and_audits_a_company(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/companies', [
            'name' => 'Athiera Polymesh LLP', 'code' => 'apl', 'email' => 'info@example.com', 'website' => 'https://example.com',
        ])->assertCreated()->assertJsonPath('data.code', 'APL');

        $company = Company::query()->firstOrFail();
        $this->assertSame($admin->id, $company->created_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'hrms.company.created']);

        $this->actingAs($admin, 'sanctum')->putJson(self::BASE."/companies/{$company->id}", ['city' => 'Surat'])
            ->assertOk()->assertJsonPath('data.city', 'Surat');
        $this->assertDatabaseHas('audit_logs', ['action' => 'hrms.company.updated']);
    }

    public function test_company_code_must_be_unique_and_valid(): void
    {
        Company::query()->create(['name' => 'Existing', 'code' => 'APL']);

        $this->actingAs($this->superAdmin(), 'sanctum')
            ->postJson(self::BASE.'/companies', ['name' => 'Another', 'code' => 'apl'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->actingAs($this->superAdmin(), 'sanctum')
            ->postJson(self::BASE.'/companies', ['name' => 'Another', 'code' => 'bad code!'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_users_without_permission_are_forbidden(): void
    {
        $user = User::factory()->create();
        $company = Company::query()->create(['name' => 'A', 'code' => 'A']);

        $this->actingAs($user, 'sanctum')->getJson(self::BASE.'/companies')->assertForbidden();
        $this->actingAs($user, 'sanctum')->postJson(self::BASE.'/companies', ['name' => 'B', 'code' => 'B'])->assertForbidden();
        $this->actingAs($user, 'sanctum')->deleteJson(self::BASE."/companies/{$company->id}")->assertForbidden();
    }

    public function test_guests_cannot_reach_hrms_endpoints(): void
    {
        $this->getJson(self::BASE.'/companies')->assertUnauthorized();
        $this->postJson(self::BASE.'/branches', [])->assertUnauthorized();
    }

    public function test_scoped_hr_user_only_sees_and_changes_their_own_company_and_branch(): void
    {
        [$alpha, $beta] = [Company::query()->create(['name' => 'Alpha', 'code' => 'ALP']), Company::query()->create(['name' => 'Beta', 'code' => 'BET'])];
        $alphaBranch = Branch::query()->create(['company_id' => $alpha->id, 'name' => 'Alpha HQ', 'code' => 'HQ']);
        $betaBranch = Branch::query()->create(['company_id' => $beta->id, 'name' => 'Beta HQ', 'code' => 'HQ']);
        $hr = $this->userWith(['hrms.companies.view', 'hrms.companies.create', 'hrms.companies.update', 'hrms.branches.view', 'hrms.branches.create', 'hrms.branches.update', 'hrms.branches.delete']);
        UserScope::query()->create(['user_id' => $hr->id, 'company_id' => $alpha->id]);

        $this->actingAs($hr, 'sanctum')->getJson(self::BASE.'/companies')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'ALP');
        $this->actingAs($hr, 'sanctum')->getJson(self::BASE."/companies/{$beta->id}")->assertForbidden();
        $this->actingAs($hr, 'sanctum')->getJson(self::BASE.'/branches')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($hr, 'sanctum')->putJson(self::BASE."/branches/{$betaBranch->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->actingAs($hr, 'sanctum')->postJson(self::BASE.'/branches', ['company_id' => $beta->id, 'name' => 'Rogue', 'code' => 'RG'])->assertForbidden();
        $this->actingAs($hr, 'sanctum')->postJson(self::BASE.'/companies', ['name' => 'New', 'code' => 'NEW'])->assertForbidden();
        $this->actingAs($hr, 'sanctum')->postJson(self::BASE.'/branches', ['company_id' => $alpha->id, 'name' => 'Alpha Plant', 'code' => 'PL'])->assertCreated();
        $this->actingAs($hr, 'sanctum')->deleteJson(self::BASE."/branches/{$alphaBranch->id}")->assertOk();
    }

    public function test_user_without_any_scope_sees_no_scoped_records(): void
    {
        Company::query()->create(['name' => 'Alpha', 'code' => 'ALP']);
        $hr = $this->userWith(['hrms.companies.view']);

        $this->actingAs($hr, 'sanctum')->getJson(self::BASE.'/companies')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_branch_scope_limits_visibility_to_that_branch(): void
    {
        $company = Company::query()->create(['name' => 'Alpha', 'code' => 'ALP']);
        $north = Branch::query()->create(['company_id' => $company->id, 'name' => 'North', 'code' => 'N']);
        Branch::query()->create(['company_id' => $company->id, 'name' => 'South', 'code' => 'S']);
        $hr = $this->userWith(['hrms.branches.view']);
        UserScope::query()->create(['user_id' => $hr->id, 'company_id' => $company->id, 'branch_id' => $north->id]);

        $this->actingAs($hr, 'sanctum')->getJson(self::BASE.'/branches')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'N');
    }

    public function test_branch_and_department_codes_are_unique_per_company_only(): void
    {
        $admin = $this->superAdmin();
        [$alpha, $beta] = [Company::query()->create(['name' => 'Alpha', 'code' => 'ALP']), Company::query()->create(['name' => 'Beta', 'code' => 'BET'])];

        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/branches', ['company_id' => $alpha->id, 'name' => 'HQ', 'code' => 'hq'])->assertCreated();
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/branches', ['company_id' => $alpha->id, 'name' => 'HQ 2', 'code' => 'HQ'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/branches', ['company_id' => $beta->id, 'name' => 'HQ', 'code' => 'HQ'])->assertCreated();
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/departments', ['company_id' => $alpha->id, 'name' => 'Finance', 'code' => 'FIN'])->assertCreated();
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/departments', ['company_id' => $alpha->id, 'name' => 'Finance 2', 'code' => 'fin'])->assertUnprocessable();
    }

    public function test_designation_department_must_belong_to_the_same_company_and_names_do_not_repeat(): void
    {
        $admin = $this->superAdmin();
        [$alpha, $beta] = [Company::query()->create(['name' => 'Alpha', 'code' => 'ALP']), Company::query()->create(['name' => 'Beta', 'code' => 'BET'])];
        $finance = Department::query()->create(['company_id' => $alpha->id, 'name' => 'Finance', 'code' => 'FIN']);

        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/designations', ['company_id' => $beta->id, 'department_id' => $finance->id, 'name' => 'Accountant'])
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/designations', ['company_id' => $alpha->id, 'department_id' => $finance->id, 'name' => 'Accountant'])->assertCreated();
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/designations', ['company_id' => $alpha->id, 'department_id' => $finance->id, 'name' => 'Accountant'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_parents_with_dependants_cannot_be_deleted_and_deletes_are_soft(): void
    {
        $admin = $this->superAdmin();
        $company = Company::query()->create(['name' => 'Alpha', 'code' => 'ALP']);
        $department = Department::query()->create(['company_id' => $company->id, 'name' => 'Finance', 'code' => 'FIN']);
        Designation::query()->create(['company_id' => $company->id, 'department_id' => $department->id, 'name' => 'Accountant']);

        $this->actingAs($admin, 'sanctum')->deleteJson(self::BASE."/departments/{$department->id}")->assertUnprocessable();
        $this->actingAs($admin, 'sanctum')->deleteJson(self::BASE."/companies/{$company->id}")->assertUnprocessable();

        Designation::query()->delete();
        $this->actingAs($admin, 'sanctum')->deleteJson(self::BASE."/departments/{$department->id}")->assertOk();
        $this->assertSoftDeleted('hrms_departments', ['id' => $department->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'hrms.department.deleted']);
    }

    public function test_grades_support_crud_search_and_filters(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/grades', ['name' => 'Senior', 'code' => 'g3', 'level' => 3])->assertCreated()->assertJsonPath('data.code', 'G3');
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE.'/grades', ['name' => 'Junior', 'code' => 'g1', 'level' => null, 'is_active' => false])->assertCreated()->assertJsonPath('data.level', 0);

        $this->actingAs($admin, 'sanctum')->getJson(self::BASE.'/grades?search=sen')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($admin, 'sanctum')->getJson(self::BASE.'/grades?is_active=0')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'G1');
        $this->actingAs($admin, 'sanctum')->getJson(self::BASE.'/grades?per_page=1')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');
    }

    public function test_company_logo_upload_validates_files_and_is_served_only_to_authorised_users(): void
    {
        Storage::fake('local');
        $admin = $this->superAdmin();
        $company = Company::query()->create(['name' => 'Alpha', 'code' => 'ALP']);

        $this->actingAs($admin, 'sanctum')->post(self::BASE."/companies/{$company->id}/logo", ['logo' => UploadedFile::fake()->create('logo.php', 5, 'application/x-php')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->actingAs($admin, 'sanctum')->post(self::BASE."/companies/{$company->id}/logo", ['logo' => UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->actingAs($admin, 'sanctum')->post(self::BASE."/companies/{$company->id}/logo", ['logo' => UploadedFile::fake()->image('logo.png', 120, 120)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.logo_url', route('api.v1.hrms.companies.logo', $company));

        $this->actingAs($admin, 'sanctum')->get(self::BASE."/companies/{$company->id}/logo")->assertOk();
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson(self::BASE."/companies/{$company->id}/logo")->assertForbidden();
    }

    public function test_user_scope_assignment_requires_settings_permission_and_consistent_branch(): void
    {
        $company = Company::query()->create(['name' => 'Alpha', 'code' => 'ALP']);
        $other = Company::query()->create(['name' => 'Beta', 'code' => 'BET']);
        $branch = Branch::query()->create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'HQ']);
        $target = User::factory()->create();

        $this->actingAs($this->userWith(['hrms.settings.view']), 'sanctum')
            ->putJson(self::BASE."/settings/user-scopes/{$target->id}", ['scopes' => []])->assertForbidden();

        $admin = $this->superAdmin();
        $this->actingAs($admin, 'sanctum')->putJson(self::BASE."/settings/user-scopes/{$target->id}", ['scopes' => [['company_id' => $other->id, 'branch_id' => $branch->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('scopes.0.branch_id');
        $this->actingAs($admin, 'sanctum')->putJson(self::BASE."/settings/user-scopes/{$target->id}", ['scopes' => [['company_id' => $company->id, 'branch_id' => $branch->id], ['company_id' => $company->id, 'branch_id' => $branch->id]]])
            ->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($admin, 'sanctum')->getJson(self::BASE."/settings/user-scopes/{$target->id}")->assertOk()->assertJsonPath('data.0.branch_id', $branch->id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'hrms.user-scope.updated']);
    }

    public function test_an_all_companies_scope_row_makes_a_user_unrestricted(): void
    {
        Company::query()->create(['name' => 'Alpha', 'code' => 'ALP']);
        Company::query()->create(['name' => 'Beta', 'code' => 'BET']);
        $hr = $this->userWith(['hrms.companies.view']);
        UserScope::query()->create(['user_id' => $hr->id, 'company_id' => null]);

        $this->actingAs($hr, 'sanctum')->getJson(self::BASE.'/companies')->assertOk()->assertJsonCount(2, 'data');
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
