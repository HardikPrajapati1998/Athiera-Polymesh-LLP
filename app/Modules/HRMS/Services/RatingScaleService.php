<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\RatingScale;
use App\Modules\HRMS\Models\ReviewCycle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class RatingScaleService extends ResourceService
{
    protected function model(): string
    {
        return RatingScale::class;
    }

    protected function auditKey(): string
    {
        return 'rating-scale';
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
        return $this->scope->constrain(RatingScale::query(), $user, 'company_id');
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        $min = $data['min_value'] ?? $model?->min_value ?? 1;
        $max = $data['max_value'] ?? $model?->max_value ?? 5;

        if ($max <= $min) {
            throw ValidationException::withMessages(['max_value' => 'The highest rating must be above the lowest.']);
        }

        foreach (array_keys($data['labels'] ?? []) as $key) {
            if (! is_numeric($key) || $key < $min || $key > $max) {
                throw ValidationException::withMessages(['labels' => "Label {$key} is outside the rating range."]);
            }
        }

        if ($model !== null && ReviewCycle::query()->where('rating_scale_id', $model->getKey())->where('status', '!=', 'draft')->exists() && ((int) $min !== $model->min_value || (int) $max !== $model->max_value)) {
            throw ValidationException::withMessages(['max_value' => 'A scale used by a launched cycle cannot change its range.']);
        }

        if (($data['is_default'] ?? false) === true) {
            RatingScale::query()->where('company_id', $companyId)->when($model, fn (Builder $query) => $query->whereKeyNot($model->getKey()))->update(['is_default' => false]);
        }
    }

    protected function assertDeletable(Model $model): void
    {
        if (ReviewCycle::query()->where('rating_scale_id', $model->getKey())->exists()) {
            throw ValidationException::withMessages(['scale' => 'Review cycles use this scale; deactivate it instead.']);
        }
    }
}
