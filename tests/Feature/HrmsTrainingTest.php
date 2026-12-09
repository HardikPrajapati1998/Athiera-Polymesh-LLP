<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Trainer;
use App\Modules\HRMS\Models\TrainingCategory;
use App\Modules\HRMS\Models\TrainingProgram;
use App\Modules\HRMS\Models\UserScope;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HrmsTrainingTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/hrms';

    private Company $company;

    private Branch $branch;

    private Department $department;

    private Designation $designation;

    private TrainingCategory $category;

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
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
        Carbon::setTestNow('2026-12-09 09:00:00');
        $this->company = Company::query()->create(['name' => 'Company A', 'code' => 'ALP']);
        $this->branch = Branch::query()->create(['company_id' => $this->company->id, 'name' => 'HQ', 'code' => 'HQ']);
        $this->department = Department::query()->create(['company_id' => $this->company->id, 'name' => 'Finance', 'code' => 'FIN']);
        $this->designation = Designation::query()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id, 'name' => 'Accountant']);
        $this->category = TrainingCategory::query()->create(['company_id' => $this->company->id, 'name' => 'Safety', 'code' => 'SAF']);
        $this->manager = $this->employee(['employee_code' => 'EMP-M', 'mobile' => '9000000010']);
        $this->employee = $this->employee(['employee_code' => 'EMP-E', 'mobile' => '9000000011', 'reporting_manager_id' => $this->manager->id]);
        $this->peer = $this->employee(['employee_code' => 'EMP-P', 'mobile' => '9000000012']);
        $staff = ['hrms.training.view', 'hrms.training-programs.view'];
        $this->managerUser = $this->linkedUser($this->manager, [...$staff, 'hrms.training.create', 'hrms.training.update']);
        $this->employeeUser = $this->linkedUser($this->employee, [...$staff, 'hrms.training.create']);
        $this->peerUser = $this->linkedUser($this->peer, [...$staff, 'hrms.training.create']);
        $this->hr = $this->userWith([...$staff, 'hrms.training.create', 'hrms.training.update', 'hrms.training-categories.view', 'hrms.training-categories.create', 'hrms.training-categories.update', 'hrms.training-categories.delete', 'hrms.trainers.view', 'hrms.trainers.create', 'hrms.trainers.update', 'hrms.trainers.delete', 'hrms.training-programs.create', 'hrms.training-programs.update', 'hrms.training-programs.delete', 'hrms.training-programs.publish', 'hrms.training-programs.close']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_categories_trainers_and_programs_are_validated(): void
    {
        $this->actingAs($this->hr, 'sanctum');
        $this->postJson(self::BASE.'/training-categories', ['company_id' => $this->company->id, 'name' => 'Dup', 'code' => 'saf'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson(self::BASE.'/training-categories', ['company_id' => $this->company->id, 'name' => 'Soft skills', 'code' => 'soft'])->assertCreated()->assertJsonPath('data.code', 'SOFT');

        $this->postJson(self::BASE.'/trainers', ['company_id' => $this->company->id])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson(self::BASE.'/trainers', ['company_id' => $this->company->id, 'employee_id' => $this->manager->id])->assertCreated()->assertJsonPath('data.is_external', false)->assertJsonPath('data.name', $this->manager->full_name);
        $external = $this->postJson(self::BASE.'/trainers', ['company_id' => $this->company->id, 'name' => 'Asha Rao', 'expertise' => 'Fire safety'])->assertCreated()->assertJsonPath('data.is_external', true)->json('data.id');

        $program = ['company_id' => $this->company->id, 'category_id' => $this->category->id, 'trainer_id' => $external, 'title' => 'Fire drill', 'start_date' => '2026-12-10', 'end_date' => '2026-12-12', 'capacity' => 2];
        $this->postJson(self::BASE.'/training-programs', [...$program, 'end_date' => '2026-12-09'])->assertStatus(422)->assertJsonValidationErrors('end_date');
        $other = Company::query()->create(['name' => 'Company B', 'code' => 'BET']);
        $foreign = Trainer::query()->create(['company_id' => $other->id, 'name' => 'Outsider', 'is_external' => true]);
        $this->postJson(self::BASE.'/training-programs', [...$program, 'trainer_id' => $foreign->id])->assertStatus(422)->assertJsonValidationErrors('trainer_id');
        $id = $this->postJson(self::BASE.'/training-programs', $program)->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');

        $this->actingAs($this->employeeUser, 'sanctum')->getJson(self::BASE.'/training-programs')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::BASE."/training-programs/{$id}")->assertForbidden();
        $this->postJson(self::BASE.'/training-programs', $program)->assertForbidden();

        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE."/training-programs/{$id}/publish")->assertOk()->assertJsonPath('data.status', 'published');
        $this->postJson(self::BASE."/training-programs/{$id}/publish")->assertStatus(422);
        $this->putJson(self::BASE."/training-programs/{$id}", ['title' => 'Fire drill v2'])->assertOk();
        $this->actingAs($this->employeeUser, 'sanctum')->getJson(self::BASE.'/training-programs')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.seats_left', 2);
        $this->getJson(self::BASE.'/training-programs/calendar?from=2026-12-01&to=2026-12-31')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->hr, 'sanctum')->deleteJson(self::BASE."/training-categories/{$this->category->id}")->assertStatus(422);
        $this->deleteJson(self::BASE."/trainers/{$external}")->assertStatus(422);
    }

    public function test_enrollment_rules_capacity_nomination_and_cancellation(): void
    {
        $program = $this->publishedProgram(['capacity' => 2]);
        $this->actingAs($this->employeeUser, 'sanctum');
        $path = self::BASE.'/training-enrollments';
        $this->postJson($path, ['program_id' => $program->id])->assertCreated()->assertJsonPath('data.0.status', 'enrolled');
        $this->postJson($path, ['program_id' => $program->id])->assertStatus(422);
        $this->postJson($path, ['program_id' => $program->id, 'employee_ids' => [$this->peer->id]])->assertForbidden();

        $this->actingAs($this->managerUser, 'sanctum')->postJson($path, ['program_id' => $program->id, 'employee_ids' => [$this->peer->id]])->assertForbidden();
        $this->postJson($path, ['program_id' => $program->id, 'employee_ids' => [$this->manager->id, $this->employee->id]])->assertStatus(422);
        $this->postJson($path, ['program_id' => $program->id])->assertCreated();

        $this->actingAs($this->peerUser, 'sanctum')->postJson($path, ['program_id' => $program->id])->assertStatus(422)->assertJsonValidationErrors('program_id');

        $enrollment = $this->actingAs($this->employeeUser, 'sanctum')->getJson($path.'?mine=1')->assertOk()->assertJsonCount(1, 'data')->json('data.0.id');
        $this->actingAs($this->peerUser, 'sanctum')->postJson($path."/{$enrollment}/cancel")->assertForbidden();
        $this->actingAs($this->employeeUser, 'sanctum')->postJson($path."/{$enrollment}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson($path."/{$enrollment}/cancel")->assertStatus(422);
        $this->postJson($path, ['program_id' => $program->id])->assertCreated()->assertJsonPath('data.0.status', 'enrolled');
        $this->actingAs($this->peerUser, 'sanctum')->getJson($path)->assertOk()->assertJsonCount(0, 'data');

        Carbon::setTestNow('2026-12-10 10:00:00');
        $again = $this->actingAs($this->employeeUser, 'sanctum')->getJson($path.'?mine=1')->json('data.0.id');
        $this->postJson($path."/{$again}/cancel")->assertStatus(422);
    }

    public function test_attendance_outcome_certificate_feedback_and_program_closing(): void
    {
        $program = $this->publishedProgram();
        $path = self::BASE.'/training-enrollments';
        $this->actingAs($this->employeeUser, 'sanctum')->postJson($path, ['program_id' => $program->id])->assertCreated();
        $this->actingAs($this->managerUser, 'sanctum')->postJson($path, ['program_id' => $program->id])->assertCreated();
        $enrollment = $this->actingAs($this->employeeUser, 'sanctum')->getJson($path.'?mine=1')->json('data.0.id');
        $mine = $this->actingAs($this->managerUser, 'sanctum')->getJson($path.'?mine=1')->json('data.0.id');

        $this->actingAs($this->hr, 'sanctum')->postJson($path."/{$enrollment}/complete", ['outcome' => 'completed'])->assertStatus(422);
        $this->postJson(self::BASE."/training-programs/{$program->id}/complete")->assertStatus(422);

        Carbon::setTestNow('2026-12-10 10:00:00');
        $attendance = self::BASE."/training-programs/{$program->id}/attendance";
        $this->actingAs($this->managerUser, 'sanctum')->getJson($attendance.'?date=2026-12-10')->assertForbidden();
        $this->actingAs($this->hr, 'sanctum')->putJson($attendance, ['date' => '2026-12-11', 'records' => [['enrollment_id' => $enrollment, 'present' => true]]])->assertStatus(422)->assertJsonValidationErrors('date');
        $this->putJson($attendance, ['date' => '2026-12-10', 'records' => [['enrollment_id' => 999, 'present' => true]]])->assertStatus(422);
        $this->postJson($path."/{$enrollment}/complete", ['outcome' => 'completed'])->assertStatus(422)->assertJsonValidationErrors('outcome');
        $this->putJson($attendance, ['date' => '2026-12-10', 'records' => [['enrollment_id' => $enrollment, 'present' => true], ['enrollment_id' => $mine, 'present' => false]]])->assertOk();
        $this->getJson($attendance.'?date=2026-12-10')->assertOk()->assertJsonCount(2, 'data')->assertJsonFragment(['present' => true]);

        $this->postJson($path."/{$mine}/complete", ['outcome' => 'failed'])->assertStatus(422)->assertJsonValidationErrors('remarks');
        $this->postJson($path."/{$mine}/complete", ['outcome' => 'failed', 'remarks' => 'Absent', 'score' => 20])->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.certificate', null);
        $this->postJson($path."/{$enrollment}/complete", ['outcome' => 'completed', 'score' => 88.5])->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.certificate.number', 'TC-000001')->assertJsonPath('data.attended_days', 1);
        $this->postJson($path."/{$enrollment}/complete", ['outcome' => 'completed'])->assertStatus(422);

        $this->actingAs($this->employeeUser, 'sanctum')->get($path."/{$enrollment}/certificate")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->peerUser, 'sanctum')->get($path."/{$enrollment}/certificate")->assertForbidden();

        $this->actingAs($this->employeeUser, 'sanctum')->postJson($path."/{$enrollment}/feedback", ['rating' => 9])->assertStatus(422);
        $this->postJson($path."/{$enrollment}/feedback", ['rating' => 4, 'comments' => 'Useful'])->assertOk()->assertJsonPath('data.feedback.rating', 4);
        $this->postJson($path."/{$enrollment}/feedback", ['rating' => 5])->assertStatus(422);
        $this->actingAs($this->peerUser, 'sanctum')->postJson($path."/{$enrollment}/feedback", ['rating' => 5])->assertForbidden();
        $this->actingAs($this->hr, 'sanctum')->getJson(self::BASE."/training-programs/{$program->id}/feedback")->assertOk()->assertJsonPath('data.average', 4)->assertJsonPath('data.count', 1);

        $this->postJson(self::BASE."/training-programs/{$program->id}/complete")->assertOk()->assertJsonPath('data.status', 'completed');
        $this->putJson(self::BASE."/training-programs/{$program->id}", ['title' => 'Late edit'])->assertStatus(422);
        $this->postJson(self::BASE."/training-programs/{$program->id}/cancel")->assertStatus(422);
    }

    public function test_self_outcome_is_blocked_and_cancelling_a_program_cancels_enrollments(): void
    {
        $program = $this->publishedProgram();
        $hrEmployee = $this->employee(['employee_code' => 'EMP-H', 'mobile' => '9000000013']);
        $hrUser = $this->linkedUser($hrEmployee, ['hrms.training.view', 'hrms.training.create', 'hrms.training.update', 'hrms.training-programs.view', 'hrms.training-programs.close']);
        UserScope::query()->create(['user_id' => $hrUser->id, 'company_id' => null]);
        $path = self::BASE.'/training-enrollments';
        $this->actingAs($hrUser, 'sanctum')->postJson($path, ['program_id' => $program->id])->assertCreated();
        $id = $this->getJson($path.'?mine=1')->json('data.0.id');
        $this->actingAs($this->employeeUser, 'sanctum')->postJson($path, ['program_id' => $program->id])->assertCreated();

        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->actingAs($hrUser, 'sanctum')->postJson($path."/{$id}/complete", ['outcome' => 'failed', 'remarks' => 'x'])->assertForbidden();

        Carbon::setTestNow('2026-12-09 09:00:00');
        $this->postJson(self::BASE."/training-programs/{$program->id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->getJson($path.'?program_id='.$program->id)->assertOk()->assertJsonPath('data.0.status', 'cancelled');
        $this->actingAs($this->employeeUser, 'sanctum')->postJson($path, ['program_id' => $program->id])->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function publishedProgram(array $overrides = []): TrainingProgram
    {
        return TrainingProgram::query()->create(array_merge([
            'company_id' => $this->company->id, 'category_id' => $this->category->id, 'title' => 'Fire drill', 'mode' => 'classroom',
            'start_date' => '2026-12-10', 'end_date' => '2026-12-12', 'status' => 'published',
        ], $overrides));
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
