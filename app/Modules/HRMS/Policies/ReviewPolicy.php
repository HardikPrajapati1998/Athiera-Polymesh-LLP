<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\Review;
use App\Modules\HRMS\Support\EmployeeAccess;

class ReviewPolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.performance.view');
    }

    public function view(User $user, Review $review): bool
    {
        return $this->viewAny($user) && $this->access->canSee($user, $review->employee);
    }

    public function self(User $user, Review $review): bool
    {
        return $user->hasPermissionTo('hrms.performance.create') && $this->access->isSelf($user, $review->employee);
    }

    public function manage(User $user, Review $review): bool
    {
        return $user->hasPermissionTo('hrms.performance.update') && $this->access->canSee($user, $review->employee);
    }

    public function decide(User $user, Review $review): bool
    {
        return $user->hasPermissionTo('hrms.performance.approve') && $this->access->canSee($user, $review->employee);
    }
}
