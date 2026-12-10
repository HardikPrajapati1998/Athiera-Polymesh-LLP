<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Shift;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ShiftService extends ResourceService
{
    protected function model(): string
    {
        return Shift::class;
    }

    protected function auditKey(): string
    {
        return 'shift';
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

    protected function counts(): array
    {
        return [];
    }

    protected function scopedQuery(User $user): Builder
    {
        return $this->scope->constrainWithOwnCompany(Shift::query(), $user, 'company_id');
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        $code = $data['code'] ?? $model?->code;

        if (Shift::query()->where('company_id', $companyId)->where('code', $code)->when($model, fn (Builder $query) => $query->whereKeyNot($model->getKey()))->exists()) {
            throw ValidationException::withMessages(['code' => 'This shift code already exists for the company.']);
        }

        if (($data['is_default'] ?? false) === true) {
            Shift::query()->where('company_id', $companyId)->when($model, fn (Builder $query) => $query->whereKeyNot($model->getKey()))->update(['is_default' => false]);
        }
    }

    protected function assertDeletable(Model $model): void
    {
        if (Employee::query()->where('shift_id', $model->getKey())->exists()) {
            throw ValidationException::withMessages(['shift' => 'Reassign the employees on this shift before deleting it.']);
        }
    }
}
