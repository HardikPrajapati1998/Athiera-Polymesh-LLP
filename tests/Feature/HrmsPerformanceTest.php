<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Goal;
use App\Modules\HRMS\Models\RatingScale;
use App\Modules\HRMS\Models\Review;
use App\Modules\HRMS\Models\ReviewCycle;
use App\Modules\HRMS\Models\UserScope;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HrmsPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/hrms';

    private Company $company;

    private Branch $branch;

    private Department $department;

    private Designation $designation;

    private RatingScale $scale;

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
        $this->scale = RatingScale::query()->create(['company_id' => $this->company->id, 'name' => '1-5', 'min_value' => 1, 'max_value' => 5, 'is_default' => true]);
        $this->manager = $this->employee(['employee_code' => 'EMP-M', 'mobile' => '9000000010']);
        $this->employee = $this->employee(['employee_code' => 'EMP-E', 'mobile' => '9000000011', 'reporting_manager_id' => $this->manager->id]);
        $this->peer = $this->employee(['employee_code' => 'EMP-P', 'mobile' => '9000000012', 'reporting_manager_id' => $this->manager->id]);
        $staff = ['hrms.performance.view', 'hrms.performance.create', 'hrms.kpis.view'];
        $this->managerUser = $this->linkedUser($this->manager, [...$staff, 'hrms.performance.update', 'hrms.improvement-plans.view', 'hrms.improvement-plans.create', 'hrms.improvement-plans.update']);
        $this->employeeUser = $this->linkedUser($this->employee, [...$staff, 'hrms.improvement-plans.view']);
        $this->peerUser = $this->linkedUser($this->peer, $staff);
        $this->hr = $this->userWith([...$staff, 'hrms.performance.update', 'hrms.performance.approve', 'hrms.performance-cycles.view', 'hrms.performance-cycles.create', 'hrms.performance-cycles.update', 'hrms.performance-cycles.delete', 'hrms.performance-cycles.launch', 'hrms.performance-cycles.close', 'hrms.kpis.create', 'hrms.kpis.update', 'hrms.rating-scales.view', 'hrms.rating-scales.create', 'hrms.rating-scales.update', 'hrms.rating-scales.delete', 'hrms.improvement-plans.view', 'hrms.improvement-plans.create', 'hrms.improvement-plans.update']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_scales_kpis_and_cycles_are_validated_and_a_launched_cycle_is_frozen(): void
    {
        $this->actingAs($this->hr, 'sanctum');
        $this->postJson(self::BASE.'/rating-scales', ['company_id' => $this->company->id, 'name' => 'Bad', 'min_value' => 5, 'max_value' => 3])->assertStatus(422)->assertJsonValidationErrors('max_value');
        $this->postJson(self::BASE.'/rating-scales', ['company_id' => $this->company->id, 'name' => 'Labelled', 'min_value' => 1, 'max_value' => 3, 'labels' => [1 => 'Low', 2 => 'Mid', 3 => 'High'], 'is_default' => true])->assertCreated()->assertJsonPath('data.labels.2', 'Mid');
        $this->assertFalse($this->scale->fresh()->is_default);
        $this->postJson(self::BASE.'/rating-scales', ['company_id' => $this->company->id, 'name' => 'Out', 'min_value' => 1, 'max_value' => 3, 'labels' => [9 => 'Nope']])->assertStatus(422);
        $this->postJson(self::BASE.'/kpis', ['company_id' => $this->company->id, 'name' => 'Sales', 'code' => 'SAL'])->assertCreated();
        $this->postJson(self::BASE.'/kpis', ['company_id' => $this->company->id, 'name' => 'Dup', 'code' => 'SAL'])->assertStatus(422)->assertJsonValidationErrors('code');

        $cycle = ['company_id' => $this->company->id, 'rating_scale_id' => $this->scale->id, 'name' => 'FY26', 'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'self_due' => '2026-12-20', 'manager_due' => '2026-12-31'];
        $this->postJson(self::BASE.'/review-cycles', [...$cycle, 'manager_due' => '2026-12-10'])->assertStatus(422)->assertJsonValidationErrors('period_end');
        $id = $this->postJson(self::BASE.'/review-cycles', $cycle)->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
        $this->postJson(self::BASE."/review-cycles/{$id}/launch")->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.reviews_count', 3);
        $this->postJson(self::BASE."/review-cycles/{$id}/launch")->assertStatus(422);
        $this->putJson(self::BASE."/review-cycles/{$id}", ['name' => 'Renamed'])->assertStatus(422);
        $this->deleteJson(self::BASE."/review-cycles/{$id}")->assertStatus(422);
        $this->putJson(self::BASE."/rating-scales/{$this->scale->id}", ['max_value' => 10])->assertStatus(422);
        $this->postJson(self::BASE."/review-cycles/{$id}/close")->assertOk()->assertJsonPath('data.status', 'closed');
        $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE."/review-cycles/{$id}/close")->assertForbidden();
    }

    public function test_goal_workflow_proposal_approval_progress_and_manager_assignment(): void
    {
        $this->actingAs($this->employeeUser, 'sanctum');
        $goal = ['title' => 'Close books by day 5', 'target' => '5 days', 'weight' => 2, 'due_date' => '2026-12-31'];
        $this->postJson(self::BASE.'/goals', [...$goal, 'due_date' => '2026-12-01'])->assertStatus(422)->assertJsonValidationErrors('due_date');
        $this->postJson(self::BASE.'/goals', [...$goal, 'employee_id' => $this->peer->id])->assertStatus(422);
        $id = $this->postJson(self::BASE.'/goals', $goal)->assertCreated()->assertJsonPath('data.status', 'proposed')->json('data.id');
        $this->postJson(self::BASE."/goals/{$id}/progress", ['progress' => 10])->assertStatus(422);
        $this->postJson(self::BASE."/goals/{$id}/approve")->assertForbidden();
        $this->putJson(self::BASE."/goals/{$id}", ['title' => 'Close books by day 4'])->assertOk();

        $this->actingAs($this->peerUser, 'sanctum')->postJson(self::BASE."/goals/{$id}/approve")->assertForbidden();
        $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE."/goals/{$id}/reject")->assertStatus(422)->assertJsonValidationErrors('note');
        $this->postJson(self::BASE."/goals/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'active');
        $this->postJson(self::BASE."/goals/{$id}/approve")->assertStatus(422);

        $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE."/goals/{$id}/progress", ['progress' => 60])->assertOk()->assertJsonPath('data.status', 'active');
        $this->putJson(self::BASE."/goals/{$id}", ['title' => 'Changed'])->assertStatus(422);
        $this->postJson(self::BASE."/goals/{$id}/progress", ['progress' => 100])->assertOk()->assertJsonPath('data.status', 'achieved');
        $this->postJson(self::BASE."/goals/{$id}/progress", ['progress' => 30])->assertStatus(422);

        $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE.'/goals', [...$goal, 'employee_id' => $this->employee->id, 'title' => 'Cut audit queries'])->assertCreated()->assertJsonPath('data.status', 'active');
        $this->getJson(self::BASE.'/goals?employee_id='.$this->employee->id)->assertOk()->assertJsonCount(2, 'data');
        $this->actingAs($this->peerUser, 'sanctum')->getJson(self::BASE.'/goals')->assertOk()->assertJsonCount(0, 'data');

        $draft = $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE.'/goals', $goal)->json('data.id');
        $this->deleteJson(self::BASE."/goals/{$draft}")->assertOk();
        $this->deleteJson(self::BASE."/goals/{$id}")->assertStatus(422);
    }

    public function test_review_with_hr_approval_hides_manager_ratings_and_calculates_weighted_scores(): void
    {
        $this->goal($this->employee, 'Close books', 3);
        $this->goal($this->employee, 'Audit queries', 1);
        $cycleId = $this->launchedCycle('manager_hr');
        $review = Review::query()->where('employee_id', $this->employee->id)->first();
        $this->assertSame(2, $review->items()->count());
        $items = $review->items->pluck('id')->all();
        $path = self::BASE."/reviews/{$review->id}";

        $this->actingAs($this->managerUser, 'sanctum')->putJson("{$path}/manager", ['submit' => true, 'overall_rating' => 4])->assertStatus(422);
        $this->actingAs($this->employeeUser, 'sanctum')->putJson("{$path}/self", ['items' => [['id' => $items[0], 'rating' => 6]]])->assertStatus(422)->assertJsonValidationErrors('items.0.rating');
        $this->putJson("{$path}/self", ['items' => [['id' => $items[0], 'rating' => 4, 'comment' => 'On time']]])->assertOk()->assertJsonPath('data.status', 'pending_self');
        $this->putJson("{$path}/self", ['submit' => true])->assertStatus(422)->assertJsonValidationErrors('items');
        $this->putJson("{$path}/self", ['items' => [['id' => $items[1], 'rating' => 2]], 'comment' => 'Good year', 'submit' => true])->assertOk()->assertJsonPath('data.status', 'self_submitted')->assertJsonPath('data.self_rating', 3.5);
        $this->putJson("{$path}/self", ['comment' => 'Edit'])->assertStatus(422);

        $this->actingAs($this->peerUser, 'sanctum')->putJson("{$path}/manager", ['overall_rating' => 3])->assertForbidden();
        $this->actingAs($this->managerUser, 'sanctum')->putJson("{$path}/manager", ['items' => [['id' => $items[0], 'rating' => 5], ['id' => $items[1], 'rating' => 3]], 'comment' => 'Strong', 'submit' => true])->assertOk()->assertJsonPath('data.status', 'manager_reviewed')->assertJsonPath('data.manager_rating', 4.5);

        $this->actingAs($this->employeeUser, 'sanctum')->getJson($path)->assertOk()->assertJsonPath('data.manager_rating', null)->assertJsonPath('data.manager_comment', null)->assertJsonPath('data.items.0.manager_rating', null);
        $this->actingAs($this->managerUser, 'sanctum')->postJson("{$path}/approve")->assertForbidden();
        $this->actingAs($this->hr, 'sanctum')->postJson("{$path}/return")->assertStatus(422)->assertJsonValidationErrors('note');
        $this->postJson("{$path}/return", ['note' => 'Justify the 5'])->assertOk()->assertJsonPath('data.status', 'self_submitted');
        $this->actingAs($this->managerUser, 'sanctum')->putJson("{$path}/manager", ['items' => [['id' => $items[0], 'rating' => 4]], 'submit' => true])->assertOk()->assertJsonPath('data.status', 'manager_reviewed')->assertJsonPath('data.manager_rating', 3.75);

        $this->actingAs($this->hr, 'sanctum')->postJson("{$path}/approve", ['final_rating' => 9])->assertStatus(422)->assertJsonValidationErrors('final_rating');
        $this->postJson("{$path}/approve", ['final_rating' => 4, 'note' => 'Calibrated'])->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.final_rating', 4);
        $this->postJson("{$path}/approve")->assertStatus(422);
        $this->actingAs($this->employeeUser, 'sanctum')->getJson($path)->assertJsonPath('data.manager_rating', 3.75);
        $this->actingAs($this->managerUser, 'sanctum')->putJson("{$path}/manager", ['overall_rating' => 1])->assertStatus(422);

        $this->getJson(self::BASE."/reviews?employee_id={$this->employee->id}&status=completed")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.cycle.id', $cycleId);
        foreach (['self-submitted', 'manager-submitted', 'return', 'approve'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => "hrms.review.{$action}"]);
        }
    }

    public function test_manager_only_flow_completes_on_submit_and_overall_rating_is_used_without_goals(): void
    {
        $this->launchedCycle('manager');
        $review = Review::query()->where('employee_id', $this->peer->id)->first();
        $path = self::BASE."/reviews/{$review->id}";

        $this->actingAs($this->peerUser, 'sanctum')->putJson("{$path}/self", ['submit' => true])->assertStatus(422)->assertJsonValidationErrors('overall_rating');
        $this->putJson("{$path}/self", ['overall_rating' => 4, 'submit' => true])->assertOk()->assertJsonPath('data.self_rating', 4);
        $this->actingAs($this->managerUser, 'sanctum')->putJson("{$path}/manager", ['overall_rating' => 3, 'comment' => 'Solid', 'submit' => true])->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.final_rating', 3);
        $this->assertNotNull(Review::query()->find($review->id)->completed_at);
    }

    public function test_manager_may_review_after_the_self_assessment_deadline_and_the_queue_shows_pending_actions(): void
    {
        $this->launchedCycle('manager');
        $review = Review::query()->where('employee_id', $this->employee->id)->first();
        $this->actingAs($this->employeeUser, 'sanctum')->getJson(self::BASE.'/reviews?awaiting_me=1')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->managerUser, 'sanctum')->getJson(self::BASE.'/reviews?awaiting_me=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.employee_id', $this->manager->id);

        Carbon::setTestNow('2026-12-21 09:00:00');
        $this->putJson(self::BASE."/reviews/{$review->id}/manager", ['overall_rating' => 2, 'submit' => true])->assertOk()->assertJsonPath('data.status', 'completed');
    }

    public function test_reviews_are_private_and_nobody_reviews_or_approves_themselves(): void
    {
        $this->launchedCycle('manager_hr');
        $mine = Review::query()->where('employee_id', $this->employee->id)->first();
        $this->actingAs($this->peerUser, 'sanctum')->getJson(self::BASE."/reviews/{$mine->id}")->assertForbidden();
        $this->getJson(self::BASE.'/reviews')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->employeeUser, 'sanctum')->putJson(self::BASE."/reviews/{$mine->id}/manager", ['overall_rating' => 5])->assertForbidden();
        $this->actingAs($this->managerUser, 'sanctum')->putJson(self::BASE."/reviews/{$mine->id}/self", ['overall_rating' => 5])->assertForbidden();
        $this->actingAs($this->userWith(['hrms.payslips.view']), 'sanctum')->getJson(self::BASE.'/reviews')->assertForbidden();

        $own = $this->linkedUser($this->employee, ['hrms.performance.view', 'hrms.performance.create', 'hrms.performance.update', 'hrms.performance.approve']);
        $this->actingAs($own, 'sanctum')->putJson(self::BASE."/reviews/{$mine->id}/manager", ['overall_rating' => 5])->assertStatus(422);
        $mine->update(['status' => 'manager_reviewed']);
        $this->postJson(self::BASE."/reviews/{$mine->id}/approve")->assertStatus(422);
    }

    public function test_feedback_is_visible_to_recipient_and_giver_only_and_improvement_plans_follow_the_reporting_line(): void
    {
        $this->actingAs($this->peerUser, 'sanctum');
        $this->postJson(self::BASE.'/feedback', ['employee_id' => $this->peer->id, 'type' => 'praise', 'message' => 'Great'])->assertStatus(422);
        $this->postJson(self::BASE.'/feedback', ['employee_id' => $this->employee->id, 'type' => 'rude', 'message' => 'x'])->assertStatus(422);
        $this->postJson(self::BASE.'/feedback', ['employee_id' => $this->employee->id, 'type' => 'praise', 'message' => 'Helped me with the audit'])->assertCreated()->assertJsonPath('data.given_by', $this->peerUser->name);
        $other = Company::query()->create(['name' => 'Company B', 'code' => 'BCO']);
        $otherBranch = Branch::query()->create(['company_id' => $other->id, 'name' => 'HQ', 'code' => 'HQ']);
        $otherDepartment = Department::query()->create(['company_id' => $other->id, 'name' => 'Ops', 'code' => 'OPS']);
        $otherDesignation = Designation::query()->create(['company_id' => $other->id, 'department_id' => $otherDepartment->id, 'name' => 'Clerk']);
        $outsider = $this->employee(['employee_code' => 'EMP-X', 'mobile' => '9000000099', 'company_id' => $other->id, 'branch_id' => $otherBranch->id, 'department_id' => $otherDepartment->id, 'designation_id' => $otherDesignation->id]);
        $this->postJson(self::BASE.'/feedback', ['employee_id' => $outsider->id, 'type' => 'praise', 'message' => 'Hi there'])->assertStatus(422);

        $this->getJson(self::BASE.'/feedback')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->employeeUser, 'sanctum')->getJson(self::BASE.'/feedback?mine=1')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->managerUser, 'sanctum')->getJson(self::BASE.'/feedback')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->userWith(['hrms.performance.view'], false), 'sanctum')->getJson(self::BASE.'/feedback')->assertOk()->assertJsonCount(0, 'data');

        $plan = ['employee_id' => $this->employee->id, 'title' => 'Improve close timelines', 'reason' => 'Missed three deadlines', 'actions' => 'Weekly check-ins', 'start_date' => '2026-12-10', 'end_date' => '2027-01-31'];
        $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE.'/improvement-plans', $plan)->assertForbidden();
        $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE.'/improvement-plans', [...$plan, 'end_date' => '2026-12-01'])->assertStatus(422);
        $this->postJson(self::BASE.'/improvement-plans', [...$plan, 'employee_id' => $this->manager->id])->assertStatus(422);
        $id = $this->postJson(self::BASE.'/improvement-plans', $plan)->assertCreated()->assertJsonPath('data.status', 'active')->json('data.id');
        $this->postJson(self::BASE.'/improvement-plans', $plan)->assertStatus(422);
        $this->actingAs($this->employeeUser, 'sanctum')->getJson(self::BASE.'/improvement-plans')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson(self::BASE."/improvement-plans/{$id}/close", ['outcome' => 'completed', 'note' => 'Done'])->assertForbidden();

        $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE."/improvement-plans/{$id}/close", ['outcome' => 'extended', 'note' => 'More time', 'end_date' => '2027-01-01'])->assertStatus(422)->assertJsonValidationErrors('end_date');
        $this->postJson(self::BASE."/improvement-plans/{$id}/close", ['outcome' => 'extended', 'note' => 'More time', 'end_date' => '2027-02-28'])->assertOk()->assertJsonPath('data.end_date', '2027-02-28')->assertJsonPath('data.status', 'active');
        $this->postJson(self::BASE."/improvement-plans/{$id}/close", ['outcome' => 'completed'])->assertStatus(422);
        $this->postJson(self::BASE."/improvement-plans/{$id}/close", ['outcome' => 'completed', 'note' => 'Targets met'])->assertOk()->assertJsonPath('data.status', 'completed');
        $this->postJson(self::BASE."/improvement-plans/{$id}/close", ['outcome' => 'cancelled', 'note' => 'again'])->assertStatus(422);
    }

    private function goal(Employee $employee, string $title, float $weight): Goal
    {
        return Goal::query()->create(['employee_id' => $employee->id, 'title' => $title, 'weight' => $weight, 'due_date' => '2026-12-31', 'status' => 'active', 'progress' => 0]);
    }

    private function launchedCycle(string $flow): int
    {
        $cycle = ReviewCycle::query()->create(['company_id' => $this->company->id, 'rating_scale_id' => $this->scale->id, 'name' => 'FY26', 'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'self_due' => '2026-12-20', 'manager_due' => '2026-12-31', 'approval_flow' => $flow, 'status' => 'draft']);
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE."/review-cycles/{$cycle->id}/launch")->assertOk();

        return $cycle->id;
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
