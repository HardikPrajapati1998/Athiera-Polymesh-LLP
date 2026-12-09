<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\ImprovementPlan;
use App\Modules\HRMS\Support\EmployeeAccess;

class ImprovementPlanPolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.improvement-plans.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.improvement-plans.create');
    }

    public function update(User $user, ImprovementPlan $plan): bool
    {
        return $user->hasPermissionTo('hrms.improvement-plans.update') && $this->access->canSee($user, $plan->employee);
    }
}
