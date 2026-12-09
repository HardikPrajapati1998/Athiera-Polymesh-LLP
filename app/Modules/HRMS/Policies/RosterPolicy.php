<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\Roster;
use App\Modules\HRMS\Support\EmployeeAccess;

class RosterPolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.rosters.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.rosters.create');
    }

    public function approveAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.rosters.approve');
    }

    public function view(User $user, Roster $model): bool
    {
        return $user->hasPermissionTo('hrms.rosters.view') && $this->access->canSee($user, $model->employee);
    }

    public function approve(User $user, Roster $model): bool
    {
        return $user->hasPermissionTo('hrms.rosters.approve') && $this->access->canSee($user, $model->employee);
    }

    public function delete(User $user, Roster $model): bool
    {
        return $user->hasPermissionTo('hrms.rosters.delete') && $this->access->canSee($user, $model->employee);
    }
}
