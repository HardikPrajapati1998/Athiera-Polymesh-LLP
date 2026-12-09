<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\LeavePolicy;
use App\Modules\HRMS\Models\LeaveType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class LeavePolicyService extends ResourceService
{
    protected function model(): string
    {
        return LeavePolicy::class;
    }

    protected function auditKey(): string
    {
        return 'leave-policy';
    }

    protected function searchable(): array
    {
        return ['name'];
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
        return $this->scope->constrain(LeavePolicy::query(), $user, 'company_id');
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        if (LeavePolicy::query()->where('company_id', $companyId)->where('name', $data['name'] ?? $model?->name)->when($model, fn (Builder $query) => $query->whereKeyNot($model->getKey()))->exists()) {
            throw ValidationException::withMessages(['name' => 'A policy with this name already exists for the company.']);
        }

        if (($data['is_default'] ?? false) === true) {
            LeavePolicy::query()->where('company_id', $companyId)->when($model, fn (Builder $query) => $query->whereKeyNot($model->getKey()))->update(['is_default' => false]);
        }
    }

    protected function assertDeletable(Model $model): void
    {
        if (LeaveType::query()->where('policy_id', $model->getKey())->exists()) {
            throw ValidationException::withMessages(['policy' => 'Reassign the leave types using this policy first.']);
        }
    }
}
