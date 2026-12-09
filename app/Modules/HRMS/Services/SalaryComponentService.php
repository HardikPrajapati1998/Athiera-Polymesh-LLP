<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\EmployeeSalaryItem;
use App\Modules\HRMS\Models\SalaryComponent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class SalaryComponentService extends ResourceService
{
    protected function model(): string
    {
        return SalaryComponent::class;
    }

    protected function auditKey(): string
    {
        return 'salary-component';
    }

    protected function searchable(): array
    {
        return ['name', 'code'];
    }

    protected function filterable(): array
    {
        return ['is_active', 'company_id', 'type'];
    }

    protected function relations(): array
    {
        return ['company:id,name,code'];
    }

    protected function ordering(Builder $query): Builder
    {
        return $query->orderBy('type', 'desc')->orderBy('sort_order')->orderBy('id');
    }

    protected function scopedQuery(User $user): Builder
    {
        return $this->scope->constrain(SalaryComponent::query(), $user, 'company_id');
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        $code = $data['code'] ?? $model?->code;

        if (SalaryComponent::withTrashed()->where('company_id', $companyId)->where('code', $code)->when($model, fn (Builder $query) => $query->whereKeyNot($model->getKey()))->exists()) {
            throw ValidationException::withMessages(['code' => 'This component code already exists for the company.']);
        }

        if ($model !== null && isset($data['type']) && $data['type'] !== $model->type && EmployeeSalaryItem::query()->where('component_id', $model->getKey())->exists()) {
            throw ValidationException::withMessages(['type' => 'A component used in salary structures cannot change between earning and deduction.']);
        }

        if (($data['is_basic'] ?? false) === true && ($data['type'] ?? $model?->type) !== 'earning') {
            throw ValidationException::withMessages(['is_basic' => 'Only an earning can be the basic salary.']);
        }
    }

    protected function assertDeletable(Model $model): void
    {
        if (EmployeeSalaryItem::query()->where('component_id', $model->getKey())->exists()) {
            throw ValidationException::withMessages(['component' => 'This component is used in salary structures; deactivate it instead.']);
        }
    }
}
