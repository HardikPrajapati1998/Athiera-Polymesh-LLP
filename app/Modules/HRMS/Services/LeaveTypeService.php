<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\LeaveApplication;
use App\Modules\HRMS\Models\LeavePolicy;
use App\Modules\HRMS\Models\LeaveTransaction;
use App\Modules\HRMS\Models\LeaveType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class LeaveTypeService extends ResourceService
{
    protected function model(): string
    {
        return LeaveType::class;
    }

    protected function auditKey(): string
    {
        return 'leave-type';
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
        return ['company:id,name,code', 'policy:id,name'];
    }

    protected function scopedQuery(User $user): Builder
    {
        return $this->scope->constrainWithOwnCompany(LeaveType::query(), $user, 'company_id');
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        $code = $data['code'] ?? $model?->code;

        if (LeaveType::query()->where('company_id', $companyId)->where('code', $code)->when($model, fn (Builder $query) => $query->whereKeyNot($model->getKey()))->exists()) {
            throw ValidationException::withMessages(['code' => 'This leave type code already exists for the company.']);
        }

        if (! empty($data['policy_id']) && ! LeavePolicy::query()->whereKey($data['policy_id'])->where('company_id', $companyId)->exists()) {
            throw ValidationException::withMessages(['policy_id' => 'The policy must belong to the selected company.']);
        }
    }

    protected function assertDeletable(Model $model): void
    {
        if (LeaveApplication::query()->where('leave_type_id', $model->getKey())->exists() || $model->getKey() && LeaveTransaction::query()->where('leave_type_id', $model->getKey())->exists()) {
            throw ValidationException::withMessages(['leave_type' => 'This leave type has applications or balances. Deactivate it instead of deleting.']);
        }
    }
}
