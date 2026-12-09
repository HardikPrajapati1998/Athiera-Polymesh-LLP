<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\Branch;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BranchService extends ResourceService
{
    protected function model(): string
    {
        return Branch::class;
    }

    protected function auditKey(): string
    {
        return 'branch';
    }

    protected function searchable(): array
    {
        return ['name', 'code', 'city', 'contact_person'];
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
        return $this->scope->constrain(Branch::query(), $user, 'company_id', 'id');
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }
    }
}
