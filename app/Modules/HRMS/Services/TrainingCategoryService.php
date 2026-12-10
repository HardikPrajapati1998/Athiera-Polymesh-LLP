<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\TrainingCategory;
use App\Modules\HRMS\Models\TrainingProgram;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class TrainingCategoryService extends ResourceService
{
    protected function model(): string
    {
        return TrainingCategory::class;
    }

    protected function auditKey(): string
    {
        return 'training-category';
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
        return $this->scope->constrainWithOwnCompany(TrainingCategory::query(), $user, 'company_id');
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        $code = $data['code'] ?? $model?->code;

        if (TrainingCategory::withTrashed()->where('company_id', $companyId)->where('code', $code)->when($model, fn (Builder $query) => $query->whereKeyNot($model->getKey()))->exists()) {
            throw ValidationException::withMessages(['code' => 'This category code already exists for the company.']);
        }
    }

    protected function assertDeletable(Model $model): void
    {
        if (TrainingProgram::query()->where('category_id', $model->getKey())->exists()) {
            throw ValidationException::withMessages(['category' => 'Programs exist in this category; deactivate it instead.']);
        }
    }
}
