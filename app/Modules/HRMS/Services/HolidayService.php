<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Holiday;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class HolidayService extends ResourceService
{
    protected function model(): string
    {
        return Holiday::class;
    }

    protected function auditKey(): string
    {
        return 'holiday';
    }

    protected function searchable(): array
    {
        return ['name'];
    }

    protected function filterable(): array
    {
        return ['is_active', 'company_id', 'type'];
    }

    protected function relations(): array
    {
        return ['company:id,name,code', 'branch:id,name,code'];
    }

    protected function scopedQuery(User $user): Builder
    {
        return $this->scope->constrainWithOwnCompany(Holiday::query(), $user, 'company_id');
    }

    protected function ordering(Builder $query): Builder
    {
        return $query->orderByDesc('holiday_date')->orderBy('id');
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $get = fn (string $key) => array_key_exists($key, $data) ? $data[$key] : $model?->{$key};
        $companyId = (int) $get('company_id');
        $branchId = $get('branch_id');

        if (! $this->scope->allows($actor, $companyId, $branchId)) {
            throw new AuthorizationException('You do not have access to this company or branch.');
        }

        if ($branchId !== null && ! Branch::query()->whereKey($branchId)->where('company_id', $companyId)->exists()) {
            throw ValidationException::withMessages(['branch_id' => 'The branch must belong to the selected company.']);
        }

        $duplicate = Holiday::query()->where('company_id', $companyId)->where('branch_id', $branchId)->whereDate('holiday_date', $get('holiday_date'))
            ->when($model, fn (Builder $query) => $query->whereKeyNot($model->getKey()))->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['holiday_date' => 'A holiday is already defined for this date.']);
        }
    }
}
