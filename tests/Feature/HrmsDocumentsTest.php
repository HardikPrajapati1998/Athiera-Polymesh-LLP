<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\DocumentCategory;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\UserScope;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HrmsDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/hrms';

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

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
        Carbon::setTestNow('2026-12-09 09:00:00');
        $this->company = Company::query()->create(['name' => 'Company A', 'code' => 'ALP']);
        $this->branch = Branch::query()->create(['company_id' => $this->company->id, 'name' => 'HQ', 'code' => 'HQ']);
        $this->department = Department::query()->create(['company_id' => $this->company->id, 'name' => 'Finance', 'code' => 'FIN']);
        $this->designation = Designation::query()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id, 'name' => 'Accountant']);
        $this->manager = $this->employee(['employee_code' => 'EMP-M', 'mobile' => '9000000010']);
        $this->employee = $this->employee(['employee_code' => 'EMP-E', 'mobile' => '9000000011', 'reporting_manager_id' => $this->manager->id]);
        $this->peer = $this->employee(['employee_code' => 'EMP-P', 'mobile' => '9000000012']);
        $staff = ['hrms.documents.view', 'hrms.documents.create', 'hrms.documents.download'];
        $this->managerUser = $this->linkedUser($this->manager, ['hrms.documents.view', 'hrms.documents.create', 'hrms.employees.view']);
        $this->employeeUser = $this->linkedUser($this->employee, $staff);
        $this->peerUser = $this->linkedUser($this->peer, $staff);
        $this->hr = $this->userWith([...$staff, 'hrms.documents.update', 'hrms.documents.verify', 'hrms.document-categories.view', 'hrms.document-categories.create', 'hrms.document-categories.update', 'hrms.document-categories.delete']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_categories_are_configurable_and_enforce_expiry(): void
    {
        $this->actingAs($this->hr, 'sanctum');
        $this->postJson(self::BASE.'/document-categories', ['company_id' => $this->company->id, 'name' => 'Passport', 'code' => 'passport', 'requires_expiry' => true])->assertCreated()->assertJsonPath('data.code', 'PASSPORT');
        $this->postJson(self::BASE.'/document-categories', ['company_id' => $this->company->id, 'name' => 'Dup', 'code' => 'PASSPORT'])->assertStatus(422)->assertJsonValidationErrors('code');

        $upload = fn (array $fields) => $this->postJson(self::BASE."/employees/{$this->employee->id}/documents", ['file' => UploadedFile::fake()->create('doc.pdf', 20, 'application/pdf'), ...$fields]);
        $this->actingAs($this->employeeUser, 'sanctum');
        $upload(['category' => 'nonsense'])->assertStatus(422)->assertJsonValidationErrors('category');
        $upload(['category' => 'PASSPORT'])->assertStatus(422)->assertJsonValidationErrors('expiry_date');
        $upload(['category' => 'PASSPORT', 'expiry_date' => '2030-01-01'])->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.is_current', true);
        $upload(['category' => 'resume'])->assertCreated();
        $this->actingAs($this->hr, 'sanctum')->deleteJson(self::BASE.'/document-categories/'.DocumentCategory::query()->first()->id)->assertStatus(422);
    }

    public function test_verification_renewal_history_and_visibility(): void
    {
        $this->actingAs($this->employeeUser, 'sanctum');
        $id = $this->postJson(self::BASE."/employees/{$this->employee->id}/documents", ['file' => UploadedFile::fake()->create('licence.pdf', 20, 'application/pdf'), 'category' => 'identity-proof', 'expiry_date' => '2027-01-15'])->assertCreated()->json('data.id');

        $this->postJson(self::BASE."/documents/{$id}/verify")->assertForbidden();
        $this->actingAs($this->peerUser, 'sanctum')->getJson(self::BASE.'/documents')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE."/documents/{$id}/reject")->assertStatus(422)->assertJsonValidationErrors('note');
        $this->postJson(self::BASE."/documents/{$id}/verify", ['note' => 'Original seen'])->assertOk()->assertJsonPath('data.status', 'verified');
        $this->postJson(self::BASE."/documents/{$id}/verify")->assertStatus(422);

        $renew = fn (array $fields) => $this->postJson(self::BASE."/documents/{$id}/renew", ['file' => UploadedFile::fake()->create('licence2.pdf', 20, 'application/pdf'), ...$fields]);
        $this->actingAs($this->employeeUser, 'sanctum');
        $renew(['expiry_date' => '2026-12-31'])->assertStatus(422)->assertJsonValidationErrors('expiry_date');
        $this->actingAs($this->peerUser, 'sanctum');
        $renew(['expiry_date' => '2030-01-01'])->assertForbidden();
        $this->actingAs($this->employeeUser, 'sanctum');
        $newId = $renew(['expiry_date' => '2032-01-01'])->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.renewal_of_id', $id)->json('data.id');
        $renew(['expiry_date' => '2033-01-01'])->assertStatus(422);

        $this->getJson(self::BASE.'/documents')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $newId);
        $this->getJson(self::BASE.'/documents?include_history=1')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson(self::BASE."/documents/{$newId}/history")->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $id)->assertJsonPath('data.1.id', $newId);
        $this->actingAs($this->peerUser, 'sanctum')->getJson(self::BASE."/documents/{$id}/history")->assertForbidden();
    }

    public function test_expiry_filters_and_reminders_are_sent_once(): void
    {
        $this->actingAs($this->employeeUser, 'sanctum');
        $upload = fn (string $category, string $expiry) => $this->postJson(self::BASE."/employees/{$this->employee->id}/documents", ['file' => UploadedFile::fake()->create('d.pdf', 20, 'application/pdf'), 'category' => $category, 'expiry_date' => $expiry])->assertCreated()->json('data.id');
        $soon = $upload('identity-proof', '2026-12-25');
        $upload('address-proof', '2028-01-01');

        $this->getJson(self::BASE.'/documents?expiring_within=30')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $soon)->assertJsonPath('data.0.days_to_expiry', 16);
        Carbon::setTestNow('2027-01-05 09:00:00');
        $this->getJson(self::BASE.'/documents?expired=1')->assertOk()->assertJsonCount(1, 'data');
        Carbon::setTestNow('2026-12-09 09:00:00');

        $this->assertSame(0, Artisan::call('hrms:document-reminders'));
        $this->assertSame(1, $this->employeeUser->notifications()->count());
        $this->assertSame(1, $this->managerUser->notifications()->count());
        $this->assertSame('hrms.document.expiring', $this->employeeUser->notifications()->first()->data['type']);
        Artisan::call('hrms:document-reminders');
        $this->assertSame(1, $this->employeeUser->notifications()->count());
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
