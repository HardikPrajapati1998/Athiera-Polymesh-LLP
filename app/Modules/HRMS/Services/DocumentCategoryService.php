<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\DocumentCategory;
use App\Modules\HRMS\Models\EmployeeDocument;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class DocumentCategoryService extends ResourceService
{
    protected function model(): string
    {
        return DocumentCategory::class;
    }

    protected function auditKey(): string
    {
        return 'document-category';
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
        return $this->scope->constrainWithOwnCompany(DocumentCategory::query(), $user, 'company_id');
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        $code = $data['code'] ?? $model?->code;

        if (DocumentCategory::withTrashed()->where('company_id', $companyId)->where('code', $code)->when($model, fn (Builder $query) => $query->whereKeyNot($model->getKey()))->exists()) {
            throw ValidationException::withMessages(['code' => 'This category code already exists for the company.']);
        }
    }

    protected function assertDeletable(Model $model): void
    {
        if (EmployeeDocument::query()->where('category', $model->code)->whereHas('employee', fn (Builder $employee) => $employee->where('company_id', $model->company_id))->exists()) {
            throw ValidationException::withMessages(['category' => 'Documents use this category; deactivate it instead.']);
        }
    }
}
