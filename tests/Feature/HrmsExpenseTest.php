<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Expense;
use App\Modules\HRMS\Models\ExpenseCategory;
use App\Modules\HRMS\Models\UserScope;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HrmsExpenseTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/hrms';

    private Company $company;

    private Branch $branch;

    private Department $department;

    private Designation $designation;

    private ExpenseCategory $travel;

    private Employee $manager;

    private Employee $employee;

    private User $managerUser;

    private User $employeeUser;

    private User $hr;

    private User $finance;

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
        $this->travel = ExpenseCategory::query()->create(['company_id' => $this->company->id, 'name' => 'Travel', 'code' => 'TRV', 'max_amount' => 5000, 'requires_receipt' => true]);
        $this->manager = $this->employee(['employee_code' => 'EMP-M', 'mobile' => '9000000010']);
        $this->employee = $this->employee(['employee_code' => 'EMP-E', 'mobile' => '9000000011', 'reporting_manager_id' => $this->manager->id]);
        $this->managerUser = $this->linkedUser($this->manager, ['hrms.expenses.view', 'hrms.expenses.approve', 'hrms.expenses.reject', 'hrms.expenses.create', 'hrms.expense-categories.view']);
        $this->employeeUser = $this->linkedUser($this->employee, ['hrms.expenses.view', 'hrms.expenses.create', 'hrms.expenses.update', 'hrms.expense-categories.view']);
        $this->hr = $this->userWith(['hrms.expenses.view', 'hrms.expenses.approve', 'hrms.expenses.reject', 'hrms.expense-categories.view', 'hrms.expense-categories.create', 'hrms.expense-categories.update', 'hrms.expense-categories.delete']);
        $this->finance = $this->userWith(['hrms.expenses.view', 'hrms.expenses.finance', 'hrms.expenses.reject', 'hrms.expenses.pay', 'hrms.expenses.export']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_claim_goes_through_manager_hr_finance_and_is_then_paid_with_history(): void
    {
        $id = $this->submitted();
        $this->actingAs($this->employeeUser, 'sanctum')->getJson(self::BASE."/expenses/{$id}")->assertJsonPath('data.pending_with', 'manager')->assertJsonPath('data.status', 'submitted');
        $this->postJson(self::BASE."/expenses/{$id}/approve")->assertForbidden();

        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE."/expenses/{$id}/approve")->assertStatus(422);
        $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE."/expenses/{$id}/approve")->assertOk()->assertJsonPath('data.pending_with', 'hr');
        $this->postJson(self::BASE."/expenses/{$id}/approve")->assertStatus(422);
        $this->actingAs($this->finance, 'sanctum')->postJson(self::BASE."/expenses/{$id}/approve")->assertStatus(422);
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE."/expenses/{$id}/approve")->assertOk()->assertJsonPath('data.pending_with', 'finance');
        $this->postJson(self::BASE."/expenses/{$id}/approve")->assertStatus(422);
        $this->actingAs($this->finance, 'sanctum')->postJson(self::BASE."/expenses/{$id}/pay", $this->payment())->assertStatus(422);
        $this->postJson(self::BASE."/expenses/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonCount(3, 'data.approvals');

        $this->postJson(self::BASE."/expenses/{$id}/pay", [...$this->payment(), 'paid_on' => '2026-12-20'])->assertStatus(422)->assertJsonValidationErrors('paid_on');
        $this->postJson(self::BASE."/expenses/{$id}/pay", $this->payment())->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.payment.reference', 'UTR123')->assertJsonPath('data.payment.amount', 1200);
        $this->postJson(self::BASE."/expenses/{$id}/pay", $this->payment())->assertStatus(422);
        $this->getJson(self::BASE.'/expenses/payments')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.payment.method', 'bank_transfer');

        foreach (['created', 'submitted', 'approve', 'paid'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => "hrms.expense.{$action}"]);
        }
    }

    public function test_claim_rules_are_enforced_on_create_and_submit(): void
    {
        $this->actingAs($this->employeeUser, 'sanctum');
        $claim = ['category_id' => $this->travel->id, 'expense_date' => '2026-12-05', 'amount' => 1200, 'description' => 'Client visit'];
        $this->postJson(self::BASE.'/expenses', [...$claim, 'expense_date' => '2026-12-20'])->assertStatus(422)->assertJsonValidationErrors('expense_date');
        $this->postJson(self::BASE.'/expenses', [...$claim, 'expense_date' => '2026-08-01'])->assertStatus(422)->assertJsonValidationErrors('expense_date');
        $this->postJson(self::BASE.'/expenses', [...$claim, 'amount' => 5001])->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->postJson(self::BASE.'/expenses', [...$claim, 'amount' => 0])->assertStatus(422);

        $other = Company::query()->create(['name' => 'Company B', 'code' => 'BCO']);
        $foreign = ExpenseCategory::query()->create(['company_id' => $other->id, 'name' => 'Foreign', 'code' => 'FOR']);
        $this->postJson(self::BASE.'/expenses', [...$claim, 'category_id' => $foreign->id])->assertStatus(422)->assertJsonValidationErrors('category_id');
        $this->travel->update(['is_active' => false]);
        $this->postJson(self::BASE.'/expenses', $claim)->assertStatus(422)->assertJsonValidationErrors('category_id');
        $this->travel->update(['is_active' => true]);

        $id = $this->postJson(self::BASE.'/expenses', $claim)->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.claim_number', 'EXP-000001')->json('data.id');
        $this->postJson(self::BASE."/expenses/{$id}/submit")->assertStatus(422)->assertJsonValidationErrors('receipts');
        $this->receipt($id);
        $this->postJson(self::BASE."/expenses/{$id}/submit")->assertOk();

        $second = $this->postJson(self::BASE.'/expenses', $claim)->assertCreated()->json('data.id');
        $this->receipt($second);
        $this->postJson(self::BASE."/expenses/{$second}/submit")->assertStatus(422)->assertJsonValidationErrors('amount');
    }

    public function test_receipts_are_limited_typed_private_and_only_editable_in_draft(): void
    {
        $this->actingAs($this->employeeUser, 'sanctum');
        $id = $this->draft();
        $this->post(self::BASE."/expenses/{$id}/receipts", ['file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('file');

        for ($i = 0; $i < 5; $i++) {
            $this->receipt($id);
        }

        $this->post(self::BASE."/expenses/{$id}/receipts", ['file' => UploadedFile::fake()->create('r.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertStatus(422);
        $receiptId = $this->getJson(self::BASE."/expenses/{$id}")->assertJsonCount(5, 'data.receipts')->json('data.receipts.0.id');
        $this->get(self::BASE."/expenses/{$id}/receipts/{$receiptId}")->assertOk();
        $this->deleteJson(self::BASE."/expenses/{$id}/receipts/{$receiptId}")->assertOk()->assertJsonCount(4, 'data.receipts');

        $this->actingAs($this->userWith(['hrms.expenses.view'], false), 'sanctum')->get(self::BASE."/expenses/{$id}/receipts/{$receiptId}")->assertStatus(404);
        $this->actingAs($this->hr, 'sanctum')->get(self::BASE.'/expenses/'.$id.'/receipts/'.Expense::query()->find($id)->receipts()->value('id'))->assertOk();

        $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE."/expenses/{$id}/submit")->assertOk();
        $this->post(self::BASE."/expenses/{$id}/receipts", ['file' => UploadedFile::fake()->create('r.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertStatus(422);
        $this->putJson(self::BASE."/expenses/{$id}", ['amount' => 10])->assertStatus(422);
        $this->deleteJson(self::BASE."/expenses/{$id}")->assertStatus(422);
    }

    public function test_draft_can_be_edited_and_deleted_only_by_its_owner(): void
    {
        $id = $this->actingAs($this->employeeUser, 'sanctum')->draft();
        $this->putJson(self::BASE."/expenses/{$id}", ['amount' => 900, 'description' => 'Taxi fare'])->assertOk()->assertJsonPath('data.amount', 900);
        $this->putJson(self::BASE."/expenses/{$id}", ['amount' => 9000])->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->actingAs($this->hr, 'sanctum')->putJson(self::BASE."/expenses/{$id}", ['amount' => 800])->assertForbidden();
        $this->deleteJson(self::BASE."/expenses/{$id}")->assertForbidden();
        $this->actingAs($this->employeeUser, 'sanctum')->deleteJson(self::BASE."/expenses/{$id}")->assertOk();
        $this->assertSame(0, Expense::query()->count());
    }

    public function test_rejection_needs_a_reason_ends_the_claim_and_cancellation_is_for_pending_claims(): void
    {
        $id = $this->submitted();
        $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE."/expenses/{$id}/reject")->assertStatus(422)->assertJsonValidationErrors('note');
        $this->postJson(self::BASE."/expenses/{$id}/reject", ['note' => 'Not a business trip'])->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.approvals.0.note', 'Not a business trip');
        $this->postJson(self::BASE."/expenses/{$id}/approve")->assertStatus(422);
        $this->actingAs($this->employeeUser, 'sanctum')->postJson(self::BASE."/expenses/{$id}/cancel")->assertStatus(422);

        $next = $this->submitted(['expense_date' => '2026-12-06']);
        $this->postJson(self::BASE."/expenses/{$next}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->actingAs($this->managerUser, 'sanctum')->postJson(self::BASE."/expenses/{$next}/approve")->assertStatus(422);
    }

    public function test_employee_without_a_manager_skips_the_manager_level_and_nobody_handles_their_own_claim(): void
    {
        $this->employee->update(['reporting_manager_id' => null]);
        $id = $this->submitted();
        $this->actingAs($this->employeeUser, 'sanctum')->getJson(self::BASE."/expenses/{$id}")->assertJsonPath('data.pending_with', 'hr');

        $self = $this->linkedUser($this->employee, ['hrms.expenses.view', 'hrms.expenses.approve', 'hrms.expenses.finance', 'hrms.expenses.pay']);
        $this->actingAs($self, 'sanctum')->postJson(self::BASE."/expenses/{$id}/approve")->assertStatus(422);
        $this->actingAs($this->hr, 'sanctum')->postJson(self::BASE."/expenses/{$id}/approve")->assertOk();
        $this->actingAs($self, 'sanctum')->postJson(self::BASE."/expenses/{$id}/approve")->assertStatus(422);
        $this->actingAs($this->finance, 'sanctum')->postJson(self::BASE."/expenses/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->actingAs($self, 'sanctum')->postJson(self::BASE."/expenses/{$id}/pay", $this->payment())->assertForbidden();
    }

    public function test_visibility_awaiting_queue_and_scoping(): void
    {
        $id = $this->submitted();
        $stranger = $this->linkedUser($this->employee(['employee_code' => 'EMP-S', 'mobile' => '9000000012']), ['hrms.expenses.view', 'hrms.expenses.create']);
        $this->actingAs($stranger, 'sanctum')->getJson(self::BASE.'/expenses')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::BASE."/expenses/{$id}")->assertForbidden();

        $this->actingAs($this->managerUser, 'sanctum')->getJson(self::BASE.'/expenses?awaiting_me=1')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->hr, 'sanctum')->getJson(self::BASE.'/expenses?awaiting_me=1')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->employeeUser, 'sanctum')->getJson(self::BASE.'/expenses?mine=1')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->userWith(['hrms.payslips.view']), 'sanctum')->getJson(self::BASE.'/expenses')->assertForbidden();

        $other = Company::query()->create(['name' => 'Company B', 'code' => 'BCO']);
        $scoped = $this->userWith(['hrms.expenses.view', 'hrms.expenses.approve'], false);
        UserScope::query()->create(['user_id' => $scoped->id, 'company_id' => $other->id]);
        $this->actingAs($scoped, 'sanctum')->getJson(self::BASE.'/expenses')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_export_needs_permission_and_categories_are_managed_safely(): void
    {
        $this->submitted();
        $this->actingAs($this->hr, 'sanctum')->get(self::BASE.'/expenses/export')->assertForbidden();
        $csv = $this->actingAs($this->finance, 'sanctum')->get(self::BASE.'/expenses/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('EXP-000001', $csv);
        $this->assertStringContainsString('EMP-E', $csv);

        $this->actingAs($this->hr, 'sanctum');
        $this->postJson(self::BASE.'/expense-categories', ['company_id' => $this->company->id, 'name' => 'Dup', 'code' => 'TRV'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson(self::BASE.'/expense-categories', ['company_id' => $this->company->id, 'name' => 'Meals', 'code' => 'MEAL', 'max_amount' => 800, 'requires_receipt' => false])->assertCreated()->assertJsonPath('data.max_amount', 800);
        $this->deleteJson(self::BASE.'/expense-categories/'.$this->travel->id)->assertStatus(422);
        $this->actingAs($this->employeeUser, 'sanctum')->getJson(self::BASE.'/expense-categories')->assertOk()->assertJsonCount(2, 'data');
        $this->postJson(self::BASE.'/expense-categories', ['company_id' => $this->company->id, 'name' => 'X', 'code' => 'X'])->assertForbidden();
    }

    private function draft(array $overrides = []): int
    {
        return $this->postJson(self::BASE.'/expenses', ['category_id' => $this->travel->id, 'expense_date' => '2026-12-05', 'amount' => 1200, 'description' => 'Client visit', ...$overrides])->assertCreated()->json('data.id');
    }

    private function receipt(int $id): void
    {
        $this->post(self::BASE."/expenses/{$id}/receipts", ['file' => UploadedFile::fake()->create('bill.pdf', 50, 'application/pdf')], ['Accept' => 'application/json'])->assertOk();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function submitted(array $overrides = []): int
    {
        $this->actingAs($this->employeeUser, 'sanctum');
        $id = $this->draft($overrides);
        $this->receipt($id);
        $this->postJson(self::BASE."/expenses/{$id}/submit")->assertOk();

        return $id;
    }

    /**
     * @return array<string, string>
     */
    private function payment(): array
    {
        return ['paid_on' => '2026-12-09', 'method' => 'bank_transfer', 'reference' => 'UTR123'];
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
