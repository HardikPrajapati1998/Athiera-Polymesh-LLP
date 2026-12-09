<?php

namespace App\Modules\HRMS\Services;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Core\Files\DocumentService;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Expense;
use App\Modules\HRMS\Models\ExpenseApproval;
use App\Modules\HRMS\Models\ExpenseCategory;
use App\Modules\HRMS\Models\ExpensePayment;
use App\Modules\HRMS\Models\ExpenseReceipt;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\Masker;
use App\Modules\HRMS\Support\NumberSequence;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Expense claims: draft → submitted → (manager → HR → finance approval) → approved → paid.
 */
class ExpenseService
{
    private const RELATIONS = ['employee:id,employee_code,first_name,middle_name,last_name,department_id,company_id', 'employee.department:id,name', 'category:id,name,code,requires_receipt', 'receipts.document:id,original_name,size_bytes', 'approvals.approver:id,name', 'payment'];

    public function __construct(
        private AuditLogger $auditLogger,
        private EmployeeAccess $access,
        private PermissionService $permissions,
        private DocumentService $documents,
        private NumberSequence $sequence,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        return $this->filtered($user, $params)->with(self::RELATIONS)->latest('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    public function show(Expense $expense): Expense
    {
        return $expense->load(self::RELATIONS);
    }

    /**
     * @param  array{category_id: int, expense_date: string, amount: numeric, description: string}  $data
     */
    public function create(User $actor, array $data): Expense
    {
        $employee = $this->ownEmployee($actor);

        return DB::transaction(function () use ($actor, $employee, $data): Expense {
            $this->validateClaim($employee, $data);
            $expense = Expense::query()->create([...$data, 'claim_number' => $this->sequence->next('expense', 'EXP-', 6), 'employee_id' => $employee->getKey(), 'status' => 'draft']);
            $this->auditLogger->record($actor, 'hrms.expense.created', $employee, [], ['claim' => $expense->claim_number, 'amount' => $expense->amount]);

            return $this->show($expense);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Expense $expense, User $actor, array $data): Expense
    {
        $this->assertDraft($expense);
        $this->validateClaim($expense->employee, [...$expense->only(['category_id', 'expense_date', 'amount', 'description']), ...$data]);
        $old = $expense->only(['category_id', 'expense_date', 'amount']);
        $expense->update($data);
        $this->auditLogger->record($actor, 'hrms.expense.updated', $expense->employee, $old, $expense->only(['category_id', 'expense_date', 'amount']), ['claim' => $expense->claim_number]);

        return $this->show($expense->refresh());
    }

    public function delete(Expense $expense, User $actor): void
    {
        $this->assertDraft($expense);
        $expense->delete();
        $this->auditLogger->record($actor, 'hrms.expense.deleted', $expense->employee, ['claim' => $expense->claim_number]);
    }

    public function addReceipt(Expense $expense, UploadedFile $file, User $actor): Expense
    {
        $this->assertDraft($expense);

        if ($expense->receipts()->count() >= app(SettingsService::class)->int('expense.max_receipts')) {
            throw ValidationException::withMessages(['file' => 'A claim can have at most '.app(SettingsService::class)->int('expense.max_receipts').' receipts.']);
        }

        return DB::transaction(function () use ($expense, $file, $actor): Expense {
            $document = $this->documents->store($file, $actor);
            ExpenseReceipt::query()->create(['expense_id' => $expense->getKey(), 'document_id' => $document->getKey()]);
            $this->auditLogger->record($actor, 'hrms.expense.receipt-added', $expense->employee, [], ['claim' => $expense->claim_number, 'document_id' => $document->getKey()]);

            return $this->show($expense);
        });
    }

    public function removeReceipt(Expense $expense, ExpenseReceipt $receipt, User $actor): Expense
    {
        $this->assertDraft($expense);
        abort_unless($receipt->expense_id === $expense->getKey(), 404);
        $document = $receipt->document;
        $receipt->delete();
        $this->documents->delete($document, $actor);

        return $this->show($expense);
    }

    public function submit(Expense $expense, User $actor): Expense
    {
        return $this->locked($expense, function (Expense $locked) use ($actor): Expense {
            $this->assertDraft($locked);
            $employee = $locked->employee;
            $this->validateClaim($employee, $locked->only(['category_id', 'expense_date', 'amount', 'description']), $locked);

            if ($locked->category->requires_receipt && $locked->receipts()->doesntExist()) {
                throw ValidationException::withMessages(['receipts' => 'Attach at least one receipt for this category.']);
            }

            $duplicate = Expense::query()->whereKeyNot($locked->getKey())->where('employee_id', $employee->getKey())->where('category_id', $locked->category_id)->whereDate('expense_date', $locked->expense_date->toDateString())
                ->where('amount', $locked->amount)->whereIn('status', ['submitted', 'approved', 'paid'])->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['amount' => 'A claim for the same category, date and amount was already submitted.']);
            }

            $locked->update(['status' => 'submitted', 'levels' => $employee->reporting_manager_id !== null ? ['manager', 'hr', 'finance'] : ['hr', 'finance'], 'current_level' => 0, 'submitted_at' => now()]);
            $this->auditLogger->record($actor, 'hrms.expense.submitted', $employee, [], ['claim' => $locked->claim_number, 'amount' => $locked->amount]);

            return $this->show($locked);
        });
    }

    public function decide(Expense $expense, string $action, User $actor, ?string $note = null): Expense
    {
        return $this->locked($expense, function (Expense $locked) use ($action, $actor, $note): Expense {
            if ($locked->status !== 'submitted') {
                throw ValidationException::withMessages(['status' => 'Only a submitted claim can be approved or rejected.']);
            }

            $role = $locked->levels[$locked->current_level];

            if (! $this->canActAt($actor, $locked, $role)) {
                throw ValidationException::withMessages(['status' => "This claim is waiting for {$role} approval, which you cannot give."]);
            }

            if ($action === 'reject' && blank($note)) {
                throw ValidationException::withMessages(['note' => 'A reason is required to reject a claim.']);
            }

            ExpenseApproval::query()->create(['expense_id' => $locked->getKey(), 'level' => $locked->current_level, 'level_role' => $role, 'approver_id' => $actor->getKey(), 'action' => $action === 'approve' ? 'approved' : 'rejected', 'note' => $note]);

            if ($action === 'reject') {
                $locked->update(['status' => 'rejected']);
            } elseif ($locked->current_level + 1 < count($locked->levels)) {
                $locked->update(['current_level' => $locked->current_level + 1]);
            } else {
                $locked->update(['status' => 'approved']);
            }

            $this->auditLogger->record($actor, "hrms.expense.{$action}", $locked->employee, [], ['claim' => $locked->claim_number, 'level' => $role, 'status' => $locked->status], ['note' => $note]);

            return $this->show($locked);
        });
    }

    public function cancel(Expense $expense, User $actor): Expense
    {
        return $this->locked($expense, function (Expense $locked) use ($actor): Expense {
            if ($locked->status !== 'submitted') {
                throw ValidationException::withMessages(['status' => 'Only a claim that is waiting for approval can be cancelled.']);
            }

            $locked->update(['status' => 'cancelled']);
            $this->auditLogger->record($actor, 'hrms.expense.cancelled', $locked->employee, ['status' => 'submitted'], ['status' => 'cancelled'], ['claim' => $locked->claim_number]);

            return $this->show($locked);
        });
    }

    /**
     * @param  array{paid_on: string, method: string, reference?: string|null, note?: string|null}  $data
     */
    public function pay(Expense $expense, User $actor, array $data): Expense
    {
        return $this->locked($expense, function (Expense $locked) use ($actor, $data): Expense {
            if ($locked->status !== 'approved') {
                throw ValidationException::withMessages(['status' => 'Only an approved claim can be paid.']);
            }

            if ($this->access->isSelf($actor, $locked->employee) && ! $this->permissions->isSuperAdministrator($actor)) {
                throw ValidationException::withMessages(['status' => 'You cannot pay your own claim.']);
            }

            if (Carbon::parse($data['paid_on'])->gt(now()->endOfDay())) {
                throw ValidationException::withMessages(['paid_on' => 'The payment date cannot be in the future.']);
            }

            ExpensePayment::query()->create([...$data, 'expense_id' => $locked->getKey(), 'amount' => $locked->amount, 'paid_by' => $actor->getKey()]);
            $locked->update(['status' => 'paid']);
            $this->auditLogger->record($actor, 'hrms.expense.paid', $locked->employee, ['status' => 'approved'], ['status' => 'paid', 'amount' => $locked->amount], ['reference' => $data['reference'] ?? null]);

            return $this->show($locked);
        });
    }

    /**
     * Payment history: paid claims the user can see.
     *
     * @param  array<string, mixed>  $params
     */
    public function payments(User $user, array $params): LengthAwarePaginator
    {
        return $this->filtered($user, [...$params, 'status' => 'paid'])->with(self::RELATIONS)->join('hrms_expense_payments as p', 'p.expense_id', '=', 'hrms_expenses.id')->orderByDesc('p.paid_on')->orderByDesc('hrms_expenses.id')->select('hrms_expenses.*')
            ->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    public function export(User $user, array $params): StreamedResponse
    {
        $query = $this->filtered($user, $params)->with(['employee:id,employee_code,first_name,middle_name,last_name', 'category:id,name', 'payment'])->orderBy('id');
        $this->auditLogger->record($user, 'hrms.expense.exported', null, [], ['filters' => array_filter($params)]);

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Claim', 'Employee ID', 'Employee', 'Category', 'Expense date', 'Amount', 'Status', 'Paid on', 'Reference']);
            $query->chunk(200, function ($expenses) use ($out): void {
                foreach ($expenses as $expense) {
                    fputcsv($out, array_map([Masker::class, 'safeCell'], [$expense->claim_number, $expense->employee->employee_code, $expense->employee->full_name, $expense->category->name, $expense->expense_date->toDateString(), $expense->amount, $expense->status, $expense->payment?->paid_on->toDateString(), $expense->payment?->reference]));
                }
            });
            fclose($out);
        }, 'expenses.csv', ['Content-Type' => 'text/csv']);
    }

    public function canActAtCurrentLevel(User $actor, Expense $expense): bool
    {
        return $expense->status === 'submitted' && $this->canActAt($actor, $expense, $expense->levels[$expense->current_level] ?? 'finance');
    }

    /**
     * @param  array<string, mixed>  $params
     * @return Builder<Expense>
     */
    private function filtered(User $user, array $params): Builder
    {
        $query = Expense::query()->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        foreach (['status', 'category_id', 'employee_id'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        if (filter_var($params['mine'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('employee_id', $this->access->currentEmployee($user)?->getKey() ?? 0);
        }

        if (filter_var($params['awaiting_me'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $ids = (clone $query)->where('status', 'submitted')->with('employee')->get()->filter(fn (Expense $expense): bool => $this->canActAtCurrentLevel($user, $expense))->pluck('id');
            $query->whereIn('hrms_expenses.id', $ids);
        }

        if (filled($params['from'] ?? null)) {
            $query->whereDate('expense_date', '>=', $params['from']);
        }

        if (filled($params['to'] ?? null)) {
            $query->whereDate('expense_date', '<=', $params['to']);
        }

        if (filled($params['search'] ?? null)) {
            $term = '%'.addcslashes(trim((string) $params['search']), '%_\\').'%';
            $query->where(fn (Builder $nested) => $nested->where('claim_number', 'like', $term)->orWhere('description', 'like', $term));
        }

        return $query;
    }

    private function canActAt(User $actor, Expense $expense, string $role): bool
    {
        if ($this->permissions->isSuperAdministrator($actor)) {
            return true;
        }

        $employee = $expense->employee;

        if ($this->access->isSelf($actor, $employee) || $expense->approvals()->where('approver_id', $actor->getKey())->exists()) {
            return false;
        }

        $permission = $role === 'finance' ? 'hrms.expenses.finance' : 'hrms.expenses.approve';

        if (! $actor->hasPermissionTo($permission)) {
            return false;
        }

        $me = $this->access->currentEmployee($actor);

        return $role === 'manager'
            ? $me !== null && in_array($employee->getKey(), $this->access->teamIds($me), true)
            : $this->access->inHrScope($actor, $employee);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateClaim(Employee $employee, array $data, ?Expense $existing = null): void
    {
        $category = ExpenseCategory::query()->where('company_id', $employee->company_id)->where('is_active', true)->find($data['category_id'] ?? 0);

        if ($category === null) {
            throw ValidationException::withMessages(['category_id' => 'Choose an active expense category of your company.']);
        }

        $date = Carbon::parse($data['expense_date'])->startOfDay();

        if ($date->isFuture() || $date->lt(now()->subDays(app(SettingsService::class)->int('expense.max_age_days'))->startOfDay())) {
            throw ValidationException::withMessages(['expense_date' => 'The expense date cannot be in the future or older than '.app(SettingsService::class)->int('expense.max_age_days').' days.']);
        }

        if ((float) $data['amount'] <= 0) {
            throw ValidationException::withMessages(['amount' => 'The amount must be greater than zero.']);
        }

        if ($category->max_amount !== null && (float) $data['amount'] > (float) $category->max_amount) {
            throw ValidationException::withMessages(['amount' => 'This category allows at most '.number_format((float) $category->max_amount, 2).' per claim.']);
        }
    }

    private function assertDraft(Expense $expense): void
    {
        if ($expense->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only a draft claim can be changed.']);
        }
    }

    private function ownEmployee(User $actor): Employee
    {
        $employee = $this->access->currentEmployee($actor);

        if ($employee === null || $employee->status !== 'active') {
            throw ValidationException::withMessages(['category_id' => 'Your account is not linked to an active employee record.']);
        }

        return $employee;
    }

    private function locked(Expense $expense, callable $callback): Expense
    {
        return DB::transaction(fn (): Expense => $callback(Expense::query()->lockForUpdate()->findOrFail($expense->getKey())));
    }
}
