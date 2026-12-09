<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;

class FeedbackPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.performance.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.performance.create');
    }
}
