<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Expense;
use App\Modules\HRMS\Models\ExpenseCategory;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ExpenseCategoryService extends ResourceService
{
    public function __construct(AuditLogger $auditLogger, HrmsAccessScope $scope, private EmployeeAccess $access)
    {
        parent::__construct($auditLogger, $scope);
    }

    protected function model(): string
    {
        return ExpenseCategory::class;
    }

    protected function auditKey(): string
    {
        return 'expense-category';
    }

    protected function searchable(): array
    {
        return ['name', 'code'];
    }

    protected function filterable(): array
    {
        return ['is_active', 'company_id'];
    }

    protected function relations(): array
    {
        return ['company:id,name,code'];
    }

    protected function scopedQuery(User $user): Builder
    {
        $own = $this->access->currentEmployee($user)?->company_id;

        return ExpenseCategory::query()->where(function (Builder $visible) use ($user, $own): void {
            $this->scope->constrain($visible, $user, 'company_id');

            if ($own !== null) {
                $visible->orWhere('company_id', $own);
            }
        });
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        $code = $data['code'] ?? $model?->code;

        if (ExpenseCategory::withTrashed()->where('company_id', $companyId)->where('code', $code)->when($model, fn (Builder $query) => $query->whereKeyNot($model->getKey()))->exists()) {
            throw ValidationException::withMessages(['code' => 'This category code already exists for the company.']);
        }
    }

    protected function assertDeletable(Model $model): void
    {
        if (Expense::query()->where('category_id', $model->getKey())->exists()) {
            throw ValidationException::withMessages(['category' => 'Claims exist for this category; deactivate it instead.']);
        }
    }
}
