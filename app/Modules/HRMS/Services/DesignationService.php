<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class DesignationService extends ResourceService
{
    protected function model(): string
    {
        return Designation::class;
    }

    protected function auditKey(): string
    {
        return 'designation';
    }

    protected function searchable(): array
    {
        return ['name'];
    }

    protected function filterable(): array
    {
        return ['is_active', 'company_id', 'department_id'];
    }

    protected function relations(): array
    {
        return ['company:id,name,code', 'department:id,name,code'];
    }

    protected function scopedQuery(User $user): Builder
    {
        return $this->scope->constrain(Designation::query(), $user, 'company_id');
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        $departmentId = array_key_exists('department_id', $data) ? $data['department_id'] : $model?->department_id;

        if ($departmentId !== null && ! Department::query()->whereKey($departmentId)->where('company_id', $companyId)->exists()) {
            throw ValidationException::withMessages(['department_id' => 'The department must belong to the selected company.']);
        }

        $duplicate = Designation::query()
            ->where('company_id', $companyId)
            ->where('department_id', $departmentId)
            ->where('name', $data['name'] ?? $model?->name)
            ->when($model, fn (Builder $query) => $query->whereKeyNot($model->getKey()))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['name' => 'This designation already exists for the selected department.']);
        }
    }
}
