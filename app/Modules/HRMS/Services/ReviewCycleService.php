<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Goal;
use App\Modules\HRMS\Models\RatingScale;
use App\Modules\HRMS\Models\Review;
use App\Modules\HRMS\Models\ReviewCycle;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Review cycles: configured as a draft, launched once (which creates one review per employee) and later closed.
 */
class ReviewCycleService extends ResourceService
{
    protected function model(): string
    {
        return ReviewCycle::class;
    }

    protected function auditKey(): string
    {
        return 'review-cycle';
    }

    protected function searchable(): array
    {
        return ['name'];
    }

    protected function filterable(): array
    {
        return ['status', 'company_id'];
    }

    protected function relations(): array
    {
        return ['company:id,name,code', 'ratingScale:id,name,min_value,max_value,labels'];
    }

    protected function counts(): array
    {
        return ['reviews'];
    }

    protected function ordering(Builder $query): Builder
    {
        return $query->orderByDesc('period_start')->orderByDesc('id');
    }

    protected function scopedQuery(User $user): Builder
    {
        return $this->scope->constrain(ReviewCycle::query(), $user, 'company_id');
    }

    protected function prepareCreate(array $data, User $actor): array
    {
        return [...$data, 'status' => 'draft', 'approval_flow' => $data['approval_flow'] ?? 'manager_hr'];
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        if ($model !== null && $model->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'A launched cycle can no longer be edited.']);
        }

        $get = fn (string $key): ?Carbon => isset($data[$key]) ? Carbon::parse($data[$key]) : $model?->{$key};
        [$start, $end, $self, $manager] = [$get('period_start'), $get('period_end'), $get('self_due'), $get('manager_due')];

        if ($end->lt($start) || $self->lt($start) || $manager->lt($self)) {
            throw ValidationException::withMessages(['period_end' => 'The period must end after it starts, and the manager review is due after the self assessment.']);
        }

        $scale = RatingScale::query()->where('company_id', $companyId)->where('is_active', true)->find($data['rating_scale_id'] ?? $model?->rating_scale_id);

        if ($scale === null) {
            throw ValidationException::withMessages(['rating_scale_id' => 'Choose an active rating scale of the same company.']);
        }
    }

    protected function assertDeletable(Model $model): void
    {
        if ($model->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only a draft cycle can be deleted.']);
        }
    }

    /**
     * Opens the cycle and creates a review for every active employee who joined before it ended.
     */
    public function launch(ReviewCycle $cycle, User $actor): ReviewCycle
    {
        return DB::transaction(function () use ($cycle, $actor): ReviewCycle {
            $locked = ReviewCycle::query()->lockForUpdate()->findOrFail($cycle->getKey());

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Only a draft cycle can be launched.']);
            }

            if (! app(HrmsAccessScope::class)->allows($actor, $locked->company_id)) {
                throw new AuthorizationException('You do not have access to this company.');
            }

            $employees = Employee::query()->where('company_id', $locked->company_id)->where('status', 'active')->whereDate('joining_date', '<=', $locked->period_end->toDateString())->get();

            if ($employees->isEmpty()) {
                throw ValidationException::withMessages(['status' => 'There are no eligible employees for this cycle.']);
            }

            foreach ($employees as $employee) {
                $review = Review::query()->create(['cycle_id' => $locked->getKey(), 'employee_id' => $employee->getKey(), 'manager_id' => $employee->reporting_manager_id, 'status' => 'pending_self']);
                $goals = Goal::query()->where('employee_id', $employee->getKey())->where('status', 'active')
                    ->where(fn (Builder $query) => $query->where('cycle_id', $locked->getKey())->orWhere(fn (Builder $open) => $open->whereNull('cycle_id')->whereDate('due_date', '>=', $locked->period_start->toDateString())->whereDate('due_date', '<=', $locked->period_end->toDateString())))->get();

                foreach ($goals as $goal) {
                    $review->items()->create(['goal_id' => $goal->getKey(), 'kpi_id' => $goal->kpi_id, 'title' => $goal->title, 'weight' => $goal->weight]);
                }
            }

            $locked->update(['status' => 'active']);
            $this->auditLogger->record($actor, 'hrms.review-cycle.launched', $locked, ['status' => 'draft'], ['status' => 'active', 'reviews' => $employees->count()]);

            return $this->show($locked);
        });
    }

    public function close(ReviewCycle $cycle, User $actor): ReviewCycle
    {
        if ($cycle->status !== 'active') {
            throw ValidationException::withMessages(['status' => 'Only an active cycle can be closed.']);
        }

        $open = $cycle->reviews()->where('status', '!=', 'completed')->count();
        $cycle->update(['status' => 'closed']);
        $this->auditLogger->record($actor, 'hrms.review-cycle.closed', $cycle, ['status' => 'active'], ['status' => 'closed', 'open_reviews' => $open]);

        return $this->show($cycle);
    }
}
