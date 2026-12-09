<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\Goal;
use App\Modules\HRMS\Support\EmployeeAccess;

class GoalPolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.performance.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.performance.create');
    }

    public function update(User $user, Goal $goal): bool
    {
        return ($user->hasPermissionTo('hrms.performance.create') || $user->hasPermissionTo('hrms.performance.update')) && $this->access->canSee($user, $goal->employee);
    }

    public function delete(User $user, Goal $goal): bool
    {
        return $this->update($user, $goal);
    }

    public function decide(User $user, Goal $goal): bool
    {
        return $user->hasPermissionTo('hrms.performance.update') && $this->access->canSee($user, $goal->employee);
    }
}
