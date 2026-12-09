<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\Department;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class DepartmentService extends ResourceService
{
    protected function model(): string
    {
        return Department::class;
    }

    protected function auditKey(): string
    {
        return 'department';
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
        return ['company:id,name,code', 'head:id,employee_code,first_name,middle_name,last_name'];
    }

    protected function counts(): array
    {
        return ['designations'];
    }

    protected function scopedQuery(User $user): Builder
    {
        return $this->scope->constrain(Department::query(), $user, 'company_id');
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        if ($model !== null && isset($data['company_id']) && (int) $data['company_id'] !== (int) $model->company_id && $model->designations()->exists()) {
            throw ValidationException::withMessages(['company_id' => 'A department with designations cannot be moved to another company.']);
        }
    }

    protected function assertDeletable(Model $model): void
    {
        if ($model->designations()->exists()) {
            throw ValidationException::withMessages(['department' => 'Remove this department\'s designations before deleting it.']);
        }
    }
}
