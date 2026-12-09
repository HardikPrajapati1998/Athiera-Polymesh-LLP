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
use App\Modules\HRMS\Models\ExpenseCategory;
use App\Modules\HRMS\Models\UserScope;
use App\Modules\HRMS\Notifications\HrmsNotification;
use App\Modules\HRMS\Services\HrmsNotifier;
use App\Modules\HRMS\Services\SettingsService;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Database\Seeders\HrmsSampleConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class HrmsSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/hrms/settings';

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

    public function test_settings_require_permission_and_expose_defaults(): void
    {
        $this->actingAs($this->employeeUser, 'sanctum');
        $this->getJson(self::BASE)->assertForbidden();

        $admin = $this->userWith(['hrms.settings.view', 'hrms.settings.manage']);
        $this->actingAs($admin, 'sanctum');
        $response = $this->getJson(self::BASE)->assertOk();
        $this->assertSame(30, collect($response->json('data.settings'))->firstWhere('key', 'separation.notice_days')['value']);
        $this->assertNotEmpty($response->json('data.templates'));
        $this->assertNotEmpty($response->json('data.sequences'));

        $viewer = $this->userWith(['hrms.settings.view']);
        $this->actingAs($viewer, 'sanctum');
        $this->putJson(self::BASE, ['values' => ['separation.notice_days' => 10]])->assertForbidden();
    }

    public function test_settings_are_validated_and_drive_behaviour(): void
    {
        $admin = $this->userWith(['hrms.settings.view', 'hrms.settings.manage']);
        $this->actingAs($admin, 'sanctum');
        $this->putJson(self::BASE, ['values' => ['separation.notice_days' => 5000]])->assertStatus(422);
        $this->putJson(self::BASE, ['values' => ['unknown.key' => 1]])->assertStatus(422);
        $this->putJson(self::BASE, ['values' => ['separation.notice_days' => 45]])->assertOk();

        $this->actingAs($this->employeeUser, 'sanctum');
        $this->postJson('/api/v1/hrms/separations', ['reason' => 'Relocating', 'requested_last_day' => '2026-12-31'])->assertCreated()->assertJsonPath('data.notice_days', 45);
    }

    public function test_sequence_prefix_can_change_but_next_number_cannot_go_backwards(): void
    {
        $admin = $this->userWith(['hrms.settings.view', 'hrms.settings.manage']);
        $this->actingAs($admin, 'sanctum');
        $this->putJson(self::BASE.'/sequences/employee', ['prefix' => 'AP-', 'padding' => 4, 'next_number' => 50])->assertOk();
        $this->putJson(self::BASE.'/sequences/employee', ['prefix' => 'AP-', 'padding' => 4, 'next_number' => 10])->assertStatus(422);
        $this->putJson(self::BASE.'/sequences/employee', ['prefix' => 'bad prefix!', 'padding' => 4, 'next_number' => 60])->assertStatus(422);
        $this->putJson(self::BASE.'/sequences/nope', ['prefix' => 'X-', 'padding' => 4, 'next_number' => 1])->assertNotFound();
    }

    public function test_workflow_notifications_use_templates_and_respect_recipients(): void
    {
        $admin = $this->userWith(['hrms.settings.view', 'hrms.settings.manage']);
        $this->actingAs($admin, 'sanctum');
        $this->putJson(self::BASE, ['templates' => ['separation.submitted' => ['title' => 'Exit alert: {employee}', 'message' => '{employee} wants to leave on {last_day}.']]])->assertOk();

        $this->actingAs($this->employeeUser, 'sanctum');
        $created = $this->postJson('/api/v1/hrms/separations', ['reason' => 'Relocating', 'requested_last_day' => '2026-12-31'])->assertCreated();

        $note = $this->managerUser->notifications()->first();
        $this->assertNotNull($note);
        $this->assertSame('Exit alert: '.$this->employee->full_name, $note->data['title']);
        $this->assertStringContainsString('2026-12-31', $note->data['message']);
        $this->assertSame(0, $this->employeeUser->notifications()->count());
        $this->assertGreaterThan(0, $this->hr->notifications()->count());

        $this->actingAs($this->managerUser, 'sanctum');
        $this->postJson('/api/v1/hrms/separations/'.$created->json('data.id').'/approve', [])->assertOk();
        $this->assertSame(1, $this->employeeUser->notifications()->count());
        $this->assertStringContainsString('approved', $this->employeeUser->notifications()->first()->data['title']);
    }

    public function test_email_channel_follows_the_setting(): void
    {
        $notifier = app(HrmsNotifier::class);
        Notification::fake();
        $notifier->send([$this->managerUser], 'onboarding.team', ['employee' => 'X']);
        Notification::assertSentTo($this->managerUser, HrmsNotification::class, fn ($n, $channels) => in_array('mail', $channels, true));

        app(SettingsService::class)->update($this->userWith(['hrms.settings.manage']), ['notifications.email_enabled' => false], []);
        Notification::fake();
        $notifier->send([$this->managerUser], 'onboarding.team', ['employee' => 'X']);
        Notification::assertSentTo($this->managerUser, HrmsNotification::class, fn ($n, $channels) => $channels === ['database']);
    }

    public function test_celebrations_command_notifies_once_per_day(): void
    {
        $this->employee->update(['date_of_birth' => '1990-12-09', 'joining_date' => '2023-12-09']);
        $this->artisan('hrms:celebrations')->assertSuccessful();
        $this->assertSame(2, $this->employeeUser->notifications()->count());
        $this->assertSame(2, $this->managerUser->notifications()->count());

        $this->artisan('hrms:celebrations')->assertSuccessful();
        $this->assertSame(2, $this->employeeUser->notifications()->count());
    }

    public function test_docs_command_writes_valid_postman_collection(): void
    {
        $path = 'storage/framework/testing/hrms-docs';
        $this->artisan('hrms:docs', ['--path' => $path])->assertSuccessful();
        $collection = json_decode(file_get_contents(base_path($path.'/postman_collection.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertNotEmpty($collection['item']);
        $this->assertStringContainsString('/settings', file_get_contents(base_path($path.'/API.md')));
        $this->assertStringContainsString('## hrms_settings', file_get_contents(base_path($path.'/DATABASE.md')));
        File::deleteDirectory(base_path($path));
    }

    public function test_sample_configuration_seeder_is_idempotent(): void
    {
        $this->seed(HrmsSampleConfigurationSeeder::class);
        $this->seed(HrmsSampleConfigurationSeeder::class);

        $this->assertSame(6, DocumentCategory::query()->where('company_id', $this->company->id)->count());
        $this->assertSame(5, ExpenseCategory::query()->where('company_id', $this->company->id)->count());
    }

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
