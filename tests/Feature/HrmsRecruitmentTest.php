<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Candidate;
use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\JobRequisition;
use App\Modules\HRMS\Models\UserScope;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HrmsRecruitmentTest extends TestCase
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
        $this->company = Company::query()->create(['name' => 'Company A', 'code' => 'ALP']);
        $this->branch = Branch::query()->create(['company_id' => $this->company->id, 'name' => 'HQ', 'code' => 'HQ']);
        $this->department = Department::query()->create(['company_id' => $this->company->id, 'name' => 'Finance', 'code' => 'FIN']);
        $this->designation = Designation::query()->create(['company_id' => $this->company->id, 'department_id' => $this->department->id, 'name' => 'Accountant']);
    }

    public function test_requisition_follows_approval_workflow_with_separation_of_duties(): void
    {
        $requester = $this->userWith(['hrms.job-requisitions.view', 'hrms.job-requisitions.create', 'hrms.job-requisitions.update', 'hrms.job-requisitions.approve']);
        $approver = $this->userWith(['hrms.job-requisitions.view', 'hrms.job-requisitions.approve', 'hrms.job-requisitions.reject']);

        $id = $this->actingAs($requester, 'sanctum')->postJson(self::BASE.'/recruitment/requisitions', $this->requisitionPayload())
            ->assertCreated()->assertJsonPath('data.requisition_code', 'REQ-0001')->assertJsonPath('data.status', 'draft')->json('data.id');

        $this->postJson(self::BASE."/recruitment/requisitions/{$id}/approve")->assertStatus(422);
        $this->postJson(self::BASE."/recruitment/requisitions/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'pending_approval');
        $this->putJson(self::BASE."/recruitment/requisitions/{$id}", ['title' => 'Changed'])->assertStatus(422);
        $this->postJson(self::BASE."/recruitment/requisitions/{$id}/approve")->assertStatus(422)->assertJsonValidationErrors('status');

        $this->actingAs($approver, 'sanctum')->postJson(self::BASE."/recruitment/requisitions/{$id}/reject")->assertStatus(422)->assertJsonValidationErrors('note');
        $this->postJson(self::BASE."/recruitment/requisitions/{$id}/approve", ['note' => 'Budget ok'])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertDatabaseHas('audit_logs', ['action' => 'hrms.requisition.approve']);
    }

    public function test_postings_and_candidates_require_an_approved_requisition(): void
    {
        $admin = $this->superAdmin();
        $draft = $this->requisition('draft');
        $this->actingAs($admin, 'sanctum');

        $this->postJson(self::BASE.'/recruitment/postings', ['requisition_id' => $draft->id, 'title' => 'Accountant'])->assertStatus(422)->assertJsonValidationErrors('requisition_id');
        $this->postJson(self::BASE.'/candidates', $this->candidatePayload($draft))->assertStatus(422)->assertJsonValidationErrors('requisition_id');

        $approved = $this->requisition('approved');
        $posting = $this->postJson(self::BASE.'/recruitment/postings', ['requisition_id' => $approved->id, 'title' => 'Accountant', 'channel' => 'naukri'])->assertCreated()->json('data.id');
        $this->postJson(self::BASE."/recruitment/postings/{$posting}/publish")->assertOk()->assertJsonPath('data.status', 'published');
        $this->postJson(self::BASE."/recruitment/postings/{$posting}/publish")->assertStatus(422);
        $this->postJson(self::BASE."/recruitment/postings/{$posting}/close")->assertOk()->assertJsonPath('data.status', 'closed');
    }

    public function test_candidate_registration_blocks_duplicates_and_records_history_and_resume(): void
    {
        Storage::fake('local');
        $requisition = $this->requisition('approved');
        $this->actingAs($this->superAdmin(), 'sanctum');

        $id = $this->postJson(self::BASE.'/candidates', $this->candidatePayload($requisition))
            ->assertCreated()->assertJsonPath('data.candidate_code', 'CAN-00001')->assertJsonPath('data.status', 'applied')->json('data.id');
        $this->postJson(self::BASE.'/candidates', $this->candidatePayload($requisition, ['mobile' => '9111111111']))->assertStatus(422)->assertJsonValidationErrors('email');

        $this->postJson(self::BASE."/candidates/{$id}/resume", ['file' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')])->assertOk()->assertJsonPath('data.has_resume', true);
        $this->postJson(self::BASE."/candidates/{$id}/resume", ['file' => UploadedFile::fake()->create('cv.exe', 10)])->assertStatus(422);
        $this->get(self::BASE."/candidates/{$id}/resume")->assertOk();
        $this->getJson(self::BASE."/candidates/{$id}/history")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_candidate_status_transitions_are_enforced_and_logged(): void
    {
        $candidate = $this->candidate();
        $this->actingAs($this->superAdmin(), 'sanctum');

        $this->postJson(self::BASE."/candidates/{$candidate->id}/status", ['status' => 'hired'])->assertStatus(422);
        $this->postJson(self::BASE."/candidates/{$candidate->id}/status", ['status' => 'rejected'])->assertStatus(422)->assertJsonValidationErrors('note');
        $this->postJson(self::BASE."/candidates/{$candidate->id}/status", ['status' => 'shortlisted'])->assertOk()->assertJsonPath('data.status', 'shortlisted');
        $this->postJson(self::BASE."/candidates/{$candidate->id}/status", ['status' => 'rejected', 'note' => 'Not a fit'])->assertOk()->assertJsonPath('data.rejection_reason', 'Not a fit');
        $this->postJson(self::BASE."/candidates/{$candidate->id}/status", ['status' => 'shortlisted'])->assertStatus(422);
        $this->assertSame(2, $candidate->statusHistory()->count());
    }

    public function test_interview_scheduling_detects_clashes_and_feedback_advances_the_candidate(): void
    {
        $candidate = $this->candidate('shortlisted');
        $second = $this->candidate('shortlisted', 'second@example.com');
        $interviewer = $this->employee();
        $at = now()->addDays(2)->setTime(10, 0)->toDateTimeString();
        $this->actingAs($this->superAdmin(), 'sanctum');

        $this->postJson(self::BASE."/candidates/{$candidate->id}/interviews", ['round_name' => 'Technical', 'mode' => 'video', 'scheduled_at' => $at, 'duration_minutes' => 60, 'interviewer_id' => $interviewer->id])
            ->assertCreated()->assertJsonPath('data.round', 1);
        $this->assertSame('interview_scheduled', $candidate->fresh()->status);

        $this->postJson(self::BASE."/candidates/{$second->id}/interviews", ['round_name' => 'Technical', 'mode' => 'video', 'scheduled_at' => now()->addDays(2)->setTime(10, 30)->toDateTimeString(), 'interviewer_id' => $interviewer->id])
            ->assertStatus(422)->assertJsonValidationErrors('interviewer_id');
        $this->postJson(self::BASE."/candidates/{$second->id}/interviews", ['round_name' => 'Technical', 'mode' => 'video', 'scheduled_at' => now()->addDays(2)->setTime(11, 0)->toDateTimeString(), 'interviewer_id' => $interviewer->id])->assertCreated();

        $interviewId = $candidate->interviews()->value('id');
        $this->postJson(self::BASE."/recruitment/interviews/{$interviewId}/feedback", ['rating' => 4, 'recommendation' => 'hire', 'feedback' => 'Strong'])->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertSame('interviewed', $candidate->fresh()->status);
        $this->postJson(self::BASE."/recruitment/interviews/{$interviewId}/feedback", ['rating' => 4, 'recommendation' => 'hire', 'feedback' => 'Again'])->assertStatus(422);
    }

    public function test_interviewer_can_give_feedback_without_update_permission_but_others_cannot(): void
    {
        $candidate = $this->candidate('shortlisted');
        $employee = $this->employee();
        $interviewerUser = $this->userWith(['hrms.profile.view']);
        $employee->update(['user_id' => $interviewerUser->id]);
        $other = $this->userWith(['hrms.interviews.view']);
        $interviewId = $this->actingAs($this->superAdmin(), 'sanctum')
            ->postJson(self::BASE."/candidates/{$candidate->id}/interviews", ['round_name' => 'HR', 'mode' => 'phone', 'scheduled_at' => now()->addDay()->toDateTimeString(), 'interviewer_id' => $employee->id])->json('data.id');

        $this->actingAs($other, 'sanctum')->postJson(self::BASE."/recruitment/interviews/{$interviewId}/feedback", ['rating' => 3, 'recommendation' => 'hold', 'feedback' => 'x'])->assertForbidden();
        $this->actingAs($interviewerUser, 'sanctum')->postJson(self::BASE."/recruitment/interviews/{$interviewId}/feedback", ['rating' => 3, 'recommendation' => 'hold', 'feedback' => 'Okay'])->assertOk();
    }

    public function test_offer_workflow_hides_ctc_and_requires_a_different_approver(): void
    {
        $candidate = $this->candidate('selected');
        $creator = $this->userWith(['hrms.candidates.view', 'hrms.offers.view', 'hrms.offers.create', 'hrms.offers.update', 'hrms.offers.approve']);
        $approver = $this->userWith(['hrms.offers.view', 'hrms.offers.approve']);

        $response = $this->actingAs($creator, 'sanctum')->postJson(self::BASE."/candidates/{$candidate->id}/offers", $this->offerPayload())
            ->assertCreated()->assertJsonPath('data.offered_ctc', null)->assertJsonPath('data.ctc_hidden', true);
        $id = $response->json('data.id');
        $this->postJson(self::BASE."/candidates/{$candidate->id}/offers", $this->offerPayload())->assertStatus(422);

        $this->postJson(self::BASE."/recruitment/offers/{$id}/send")->assertStatus(422);
        $this->postJson(self::BASE."/recruitment/offers/{$id}/submit")->assertOk();
        $this->postJson(self::BASE."/recruitment/offers/{$id}/approve")->assertStatus(422);
        $this->actingAs($approver, 'sanctum')->postJson(self::BASE."/recruitment/offers/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');

        $admin = $this->superAdmin();
        $this->actingAs($admin, 'sanctum')->postJson(self::BASE."/recruitment/offers/{$id}/send")->assertOk();
        $this->assertSame('offered', $candidate->fresh()->status);
        $this->getJson(self::BASE.'/recruitment/offers')->assertJsonPath('data.0.offered_ctc', '650000.00');
        $this->postJson(self::BASE."/recruitment/offers/{$id}/withdraw")->assertOk();
        $this->assertSame('selected', $candidate->fresh()->status);
    }

    public function test_declined_offer_rejects_the_candidate(): void
    {
        $candidate = $this->candidate('selected');
        $this->actingAs($this->superAdmin(), 'sanctum');
        $id = $this->postJson(self::BASE."/candidates/{$candidate->id}/offers", $this->offerPayload())->json('data.id');
        $this->postJson(self::BASE."/recruitment/offers/{$id}/submit");
        $this->postJson(self::BASE."/recruitment/offers/{$id}/approve");
        $this->postJson(self::BASE."/recruitment/offers/{$id}/send");
        $this->postJson(self::BASE."/recruitment/offers/{$id}/decline")->assertStatus(422);
        $this->postJson(self::BASE."/recruitment/offers/{$id}/decline", ['note' => 'Better offer'])->assertOk();
        $this->assertSame('rejected', $candidate->fresh()->status);
    }

    public function test_conversion_creates_one_employee_starts_onboarding_and_blocks_repeats(): void
    {
        Storage::fake('local');
        $candidate = $this->candidate('selected');
        $this->actingAs($this->superAdmin(), 'sanctum');
        $this->postJson(self::BASE."/candidates/{$candidate->id}/resume", ['file' => UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf')])->assertOk();
        $offerId = $this->postJson(self::BASE."/candidates/{$candidate->id}/offers", $this->offerPayload())->json('data.id');

        $this->postJson(self::BASE."/candidates/{$candidate->id}/convert", $this->convertPayload())->assertStatus(422);
        foreach (['submit', 'approve', 'send', 'accept'] as $action) {
            $this->postJson(self::BASE."/recruitment/offers/{$offerId}/{$action}")->assertOk();
        }

        $this->postJson(self::BASE."/candidates/{$candidate->id}/convert", ['gender' => 'female'])->assertStatus(422)->assertJsonValidationErrors('date_of_birth');
        $this->postJson(self::BASE."/candidates/{$candidate->id}/convert", $this->convertPayload())
            ->assertCreated()->assertJsonPath('data.status', 'hired')->assertJsonPath('employee.employee_code', 'EMP-00001');

        $this->postJson(self::BASE."/candidates/{$candidate->id}/convert", $this->convertPayload(['email' => 'other@alp.test']))->assertStatus(422);
        $this->assertSame(1, Employee::query()->count());
        $this->assertSame(1, Candidate::query()->whereNotNull('employee_id')->count());
        $this->assertDatabaseHas('hrms_employee_documents', ['category' => 'resume']);
        $this->assertDatabaseHas('hrms_onboarding', ['employee_id' => Employee::query()->value('id'), 'status' => 'in_progress']);
        $this->putJson(self::BASE."/candidates/{$candidate->id}", ['notes' => 'edit'])->assertStatus(422);
    }

    public function test_conversion_requires_selected_candidate_and_free_vacancy_and_closes_the_requisition(): void
    {
        $this->actingAs($this->superAdmin(), 'sanctum');
        $applied = $this->candidate('applied');
        $this->postJson(self::BASE."/candidates/{$applied->id}/convert", $this->convertPayload())->assertStatus(422);

        $first = $this->candidate('selected', 'one@example.com');
        $second = $this->candidate('selected', 'two@example.com', $first->requisition_id, '9222222222');
        $this->postJson(self::BASE."/candidates/{$first->id}/convert", $this->convertPayload(['email' => 'one@alp.test']))->assertCreated();
        $this->assertSame('closed', $first->requisition->fresh()->status);
        $this->postJson(self::BASE."/candidates/{$second->id}/convert", $this->convertPayload(['email' => 'two@alp.test']))->assertStatus(422);
        $this->assertSame(1, Employee::query()->count());
    }

    public function test_company_scope_limits_recruitment_data(): void
    {
        $candidate = $this->candidate();
        $otherCompany = Company::query()->create(['name' => 'Other', 'code' => 'OTH']);
        $user = $this->userWith(['hrms.candidates.view', 'hrms.job-requisitions.view'], false);
        UserScope::query()->create(['user_id' => $user->id, 'company_id' => $otherCompany->id]);

        $this->actingAs($user, 'sanctum')->getJson(self::BASE.'/candidates')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::BASE."/candidates/{$candidate->id}")->assertForbidden();
        $this->getJson(self::BASE.'/recruitment/requisitions')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_recruitment_endpoints_require_permissions(): void
    {
        $candidate = $this->candidate();
        $nobody = $this->userWith(['hrms.profile.view']);
        $this->getJson(self::BASE.'/candidates')->assertUnauthorized();
        $this->actingAs($nobody, 'sanctum');
        $this->getJson(self::BASE.'/candidates')->assertForbidden();
        $this->postJson(self::BASE.'/candidates', [])->assertForbidden();
        $this->postJson(self::BASE."/candidates/{$candidate->id}/convert", $this->convertPayload())->assertForbidden();
        $this->getJson(self::BASE.'/recruitment/requisitions')->assertForbidden();
        $this->getJson(self::BASE.'/onboarding')->assertForbidden();
    }

    public function test_onboarding_checklist_tracks_progress_and_completes(): void
    {
        $candidate = $this->candidate('selected');
        $this->actingAs($this->superAdmin(), 'sanctum');
        $this->postJson(self::BASE."/candidates/{$candidate->id}/convert", $this->convertPayload())->assertCreated();
        $onboarding = $this->getJson(self::BASE.'/onboarding')->assertOk()->assertJsonCount(1, 'data')->json('data.0');
        $this->assertSame(2, $onboarding['done_count']);

        $detail = $this->getJson(self::BASE."/onboarding/{$onboarding['id']}")->assertOk()->json('data');
        $this->assertCount(8, $detail['tasks']);
        $pending = collect($detail['tasks'])->where('status', 'pending')->values();

        $this->patchJson(self::BASE.'/onboarding/tasks/'.$pending[0]['id'], ['status' => 'waived'])->assertStatus(422)->assertJsonValidationErrors('notes');

        foreach ($pending as $task) {
            $this->patchJson(self::BASE.'/onboarding/tasks/'.$task['id'], ['status' => 'done'])->assertOk();
        }

        $this->getJson(self::BASE."/onboarding/{$onboarding['id']}")->assertJsonPath('data.status', 'completed');
        $this->patchJson(self::BASE.'/onboarding/tasks/'.$pending[0]['id'], ['status' => 'pending'])->assertOk()->assertJsonPath('data.status', 'in_progress');
    }

    private function requisition(string $status = 'approved', int $vacancies = 1): JobRequisition
    {
        return JobRequisition::query()->create([
            'requisition_code' => 'REQ-'.str_pad((string) (JobRequisition::query()->count() + 90), 4, '0', STR_PAD_LEFT), 'company_id' => $this->company->id, 'branch_id' => $this->branch->id,
            'department_id' => $this->department->id, 'designation_id' => $this->designation->id, 'title' => 'Accountant', 'vacancies' => $vacancies, 'employment_type' => 'full_time', 'status' => $status,
        ]);
    }

    private function candidate(string $status = 'applied', string $email = 'asha@example.com', ?int $requisitionId = null, string $mobile = '9111111110'): Candidate
    {
        $requisitionId ??= $this->requisition()->id;

        return Candidate::query()->create([
            'candidate_code' => 'CAN-'.random_int(10000, 99999), 'requisition_id' => $requisitionId, 'company_id' => $this->company->id,
            'first_name' => 'Asha', 'last_name' => 'Patel', 'email' => $email, 'mobile' => $mobile, 'status' => $status,
        ]);
    }

    private function employee(): Employee
    {
        return Employee::query()->create([
            'employee_code' => 'EMP-X'.random_int(1000, 9999), 'first_name' => 'Ravi', 'last_name' => 'Mehta', 'gender' => 'male', 'date_of_birth' => '1985-01-01', 'mobile' => '9000000009',
            'company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'department_id' => $this->department->id, 'designation_id' => $this->designation->id,
            'employment_type' => 'full_time', 'joining_date' => '2020-01-01', 'status' => 'active',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function requisitionPayload(): array
    {
        return ['company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'department_id' => $this->department->id, 'designation_id' => $this->designation->id, 'title' => 'Senior Accountant', 'vacancies' => 2, 'employment_type' => 'full_time'];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function candidatePayload(JobRequisition $requisition, array $overrides = []): array
    {
        return array_merge(['requisition_id' => $requisition->id, 'first_name' => 'Asha', 'last_name' => 'Patel', 'email' => 'asha@example.com', 'mobile' => '9111111110'], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function offerPayload(): array
    {
        return ['branch_id' => $this->branch->id, 'department_id' => $this->department->id, 'designation_id' => $this->designation->id, 'employment_type' => 'full_time', 'joining_date' => now()->addMonth()->toDateString(), 'offered_ctc' => 650000];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function convertPayload(array $overrides = []): array
    {
        return array_merge(['gender' => 'female', 'date_of_birth' => '1995-05-05', 'joining_date' => now()->addMonth()->toDateString()], $overrides);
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
