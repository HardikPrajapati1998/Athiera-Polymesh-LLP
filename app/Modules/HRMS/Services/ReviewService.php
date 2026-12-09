<?php

namespace App\Modules\HRMS\Services;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Review;
use App\Modules\HRMS\Support\EmployeeAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Review workflow: pending_self → self_submitted → manager_reviewed → completed (HR approval is skipped when the cycle's flow is manager-only).
 */
class ReviewService
{
    private const RELATIONS = ['employee:id,user_id,employee_code,first_name,middle_name,last_name,department_id,company_id', 'employee.department:id,name', 'manager:id,employee_code,first_name,middle_name,last_name', 'cycle:id,name,period_start,period_end,self_due,manager_due,approval_flow,status,rating_scale_id', 'cycle.ratingScale:id,name,min_value,max_value,labels', 'items'];

    public function __construct(private AuditLogger $auditLogger, private EmployeeAccess $access, private PermissionService $permissions) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = Review::query()->with(self::RELATIONS)->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        foreach (['cycle_id', 'status', 'employee_id'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        if (filter_var($params['mine'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('employee_id', $this->access->currentEmployee($user)?->getKey() ?? 0);
        }

        if (filter_var($params['awaiting_me'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereIn('id', (clone $query)->whereIn('status', ['pending_self', 'self_submitted', 'manager_reviewed'])->get()->filter(fn (Review $review): bool => $this->actionFor($user, $review) !== null)->pluck('id'));
        }

        return $query->orderByDesc('cycle_id')->orderBy('employee_id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    public function show(Review $review): Review
    {
        return $review->load(self::RELATIONS);
    }

    /**
     * Saves the employee's own ratings; with $submit the assessment is sent to the manager.
     *
     * @param  array{items?: list<array{id: int, rating?: int|null, comment?: string|null}>, comment?: string|null, overall_rating?: int|null}  $data
     */
    public function saveSelf(Review $review, User $actor, array $data, bool $submit): Review
    {
        return $this->locked($review, function (Review $locked) use ($actor, $data, $submit): Review {
            if (! $this->access->isSelf($actor, $locked->employee)) {
                throw ValidationException::withMessages(['status' => 'Only the employee can write their self assessment.']);
            }

            $this->assertOpen($locked, ['pending_self'], 'The self assessment has already been submitted.');
            $overall = $this->apply($locked, $data, 'self');

            if ($submit) {
                $this->assertComplete($locked, 'self', $overall);
            }

            $locked->update(['self_comment' => $data['comment'] ?? $locked->self_comment, 'self_rating' => $overall, ...($submit ? ['status' => 'self_submitted', 'self_submitted_at' => now()] : [])]);
            $this->auditLogger->record($actor, $submit ? 'hrms.review.self-submitted' : 'hrms.review.self-saved', $locked->employee, [], ['cycle' => $locked->cycle->name, 'rating' => $overall]);

            return $this->show($locked);
        });
    }

    /**
     * @param  array{items?: list<array{id: int, rating?: int|null, comment?: string|null}>, comment?: string|null, overall_rating?: int|null}  $data
     */
    public function saveManager(Review $review, User $actor, array $data, bool $submit): Review
    {
        return $this->locked($review, function (Review $locked) use ($actor, $data, $submit): Review {
            if (! $this->canManage($actor, $locked)) {
                throw ValidationException::withMessages(['status' => 'You are not the reviewer for this employee.']);
            }

            $late = $locked->status === 'pending_self' && $locked->cycle->self_due->lt(now()->startOfDay());
            $this->assertOpen($locked, $late ? ['pending_self', 'self_submitted'] : ['self_submitted'], 'The manager review opens once the employee has submitted their self assessment.');
            $overall = $this->apply($locked, $data, 'manager');

            if ($submit) {
                $this->assertComplete($locked, 'manager', $overall);
            }

            $values = ['manager_comment' => $data['comment'] ?? $locked->manager_comment, 'manager_rating' => $overall];

            if ($submit) {
                $values += $locked->cycle->approval_flow === 'manager'
                    ? ['status' => 'completed', 'final_rating' => $overall, 'completed_at' => now(), 'completed_by' => $actor->getKey(), 'manager_submitted_at' => now()]
                    : ['status' => 'manager_reviewed', 'manager_submitted_at' => now()];
            }

            $locked->update($values);
            $this->auditLogger->record($actor, $submit ? 'hrms.review.manager-submitted' : 'hrms.review.manager-saved', $locked->employee, [], ['cycle' => $locked->cycle->name, 'rating' => $overall, 'status' => $locked->status]);

            return $this->show($locked);
        });
    }

    /**
     * HR confirms the manager's review (optionally calibrating the final rating) or sends it back.
     */
    public function decide(Review $review, string $action, User $actor, ?string $note = null, ?int $finalRating = null): Review
    {
        return $this->locked($review, function (Review $locked) use ($action, $actor, $note, $finalRating): Review {
            $this->assertOpen($locked, ['manager_reviewed'], 'Only a review submitted by the manager can be approved or returned.');

            if ($this->access->isSelf($actor, $locked->employee) && ! $this->permissions->isSuperAdministrator($actor)) {
                throw ValidationException::withMessages(['status' => 'You cannot approve your own review.']);
            }

            if ($action === 'return') {
                if (blank($note)) {
                    throw ValidationException::withMessages(['note' => 'Say what the manager should revisit.']);
                }

                $locked->update(['status' => 'self_submitted', 'decision_note' => $note]);
            } else {
                $scale = $locked->cycle->ratingScale;

                if ($finalRating !== null && ($finalRating < $scale->min_value || $finalRating > $scale->max_value)) {
                    throw ValidationException::withMessages(['final_rating' => "The rating must be between {$scale->min_value} and {$scale->max_value}."]);
                }

                $locked->update(['status' => 'completed', 'final_rating' => $finalRating ?? $locked->manager_rating, 'decision_note' => $note, 'completed_at' => now(), 'completed_by' => $actor->getKey()]);
            }

            $this->auditLogger->record($actor, "hrms.review.{$action}", $locked->employee, [], ['cycle' => $locked->cycle->name, 'status' => $locked->status, 'final_rating' => $locked->final_rating], ['note' => $note]);

            return $this->show($locked);
        });
    }

    public function canManage(User $actor, Review $review): bool
    {
        if ($this->permissions->isSuperAdministrator($actor)) {
            return true;
        }

        if ($this->access->isSelf($actor, $review->employee) || ! $actor->hasPermissionTo('hrms.performance.update')) {
            return false;
        }

        $me = $this->access->currentEmployee($actor);

        if ($me !== null && in_array($review->employee_id, $this->access->teamIds($me), true)) {
            return true;
        }

        return $actor->hasPermissionTo('hrms.performance.approve') && $this->access->inHrScope($actor, $review->employee);
    }

    /**
     * What this user should do next on the review: 'self', 'manager' or 'hr', or null when nothing is expected of them.
     */
    public function actionFor(User $user, Review $review): ?string
    {
        return match ($review->status) {
            'pending_self' => $this->access->isSelf($user, $review->employee) ? 'self' : ($review->cycle->self_due->lt(now()->startOfDay()) && $this->canManage($user, $review) ? 'manager' : null),
            'self_submitted' => $this->canManage($user, $review) ? 'manager' : null,
            'manager_reviewed' => $user->hasPermissionTo('hrms.performance.approve') && $this->access->inHrScope($user, $review->employee) ? 'hr' : null,
            default => null,
        };
    }

    /**
     * Stores ratings on the items (or the overall rating when there are none) and returns the weighted average.
     *
     * @param  array<string, mixed>  $data
     */
    private function apply(Review $review, array $data, string $side): ?float
    {
        $scale = $review->cycle->ratingScale;
        $check = function (mixed $value, string $field) use ($scale): ?int {
            if ($value === null || $value === '') {
                return null;
            }

            if (! is_numeric($value) || $value < $scale->min_value || $value > $scale->max_value) {
                throw ValidationException::withMessages([$field => "Ratings must be between {$scale->min_value} and {$scale->max_value}."]);
            }

            return (int) $value;
        };

        foreach ($data['items'] ?? [] as $index => $row) {
            $item = $review->items->firstWhere('id', $row['id'] ?? 0);

            if ($item === null) {
                throw ValidationException::withMessages(["items.{$index}.id" => 'This item does not belong to the review.']);
            }

            $item->update(["{$side}_rating" => $check($row['rating'] ?? null, "items.{$index}.rating"), "{$side}_comment" => $row['comment'] ?? null]);
        }

        $review->load('items');

        if ($review->items->isEmpty()) {
            $overall = $check($data['overall_rating'] ?? $review->{"{$side}_rating"}, 'overall_rating');

            return $overall === null ? null : (float) $overall;
        }

        $rated = $review->items->filter(fn ($item): bool => $item->{"{$side}_rating"} !== null);
        $weight = $rated->sum('weight');

        return $weight > 0 ? round($rated->sum(fn ($item): float => $item->{"{$side}_rating"} * $item->weight) / $weight, 2) : null;
    }

    private function assertComplete(Review $review, string $side, ?float $overall): void
    {
        $missing = $review->items->isEmpty() ? $overall === null : $review->items->contains(fn ($item): bool => $item->{"{$side}_rating"} === null);

        if ($missing) {
            throw ValidationException::withMessages([$review->items->isEmpty() ? 'overall_rating' : 'items' => 'Rate every item before submitting.']);
        }
    }

    /**
     * @param  list<string>  $statuses
     */
    private function assertOpen(Review $review, array $statuses, string $message): void
    {
        if ($review->cycle->status !== 'active') {
            throw ValidationException::withMessages(['status' => 'This review cycle is not active.']);
        }

        if (! in_array($review->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    private function locked(Review $review, callable $callback): Review
    {
        return DB::transaction(function () use ($review, $callback): Review {
            $locked = Review::query()->lockForUpdate()->findOrFail($review->getKey());
            $locked->load(['cycle.ratingScale', 'employee', 'items']);

            return $callback($locked);
        });
    }
}
