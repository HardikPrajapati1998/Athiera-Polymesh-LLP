<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\Separation;
use App\Modules\HRMS\Support\EmployeeAccess;

class SeparationPolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.separation.view');
    }

    public function view(User $user, Separation $separation): bool
    {
        return $this->viewAny($user) && $this->access->canSee($user, $separation->employee);
    }

    /** Own resignation (create) or an HR-initiated separation (update); the service checks the target. */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.separation.create') || $user->hasPermissionTo('hrms.separation.update');
    }

    public function approve(User $user, Separation $separation): bool
    {
        return $user->hasPermissionTo('hrms.separation.approve') && $this->access->canSee($user, $separation->employee);
    }

    public function reject(User $user, Separation $separation): bool
    {
        return $user->hasPermissionTo('hrms.separation.reject') && $this->access->canSee($user, $separation->employee);
    }

    public function withdraw(User $user, Separation $separation): bool
    {
        return ($this->access->isSelf($user, $separation->employee) && $user->hasPermissionTo('hrms.separation.create'))
            || $this->manage($user, $separation);
    }

    /** HR processing: exit interview, assets, settlement lines and completion. */
    public function manage(User $user, Separation $separation): bool
    {
        return $user->hasPermissionTo('hrms.separation.update') && $this->access->inHrScope($user, $separation->employee);
    }

    public function clear(User $user, Separation $separation): bool
    {
        return $user->hasPermissionTo('hrms.separation.clear') && $this->access->inHrScope($user, $separation->employee);
    }

    public function settle(User $user, Separation $separation): bool
    {
        return $user->hasPermissionTo('hrms.separation.settle') && $this->access->inHrScope($user, $separation->employee);
    }

    public function letter(User $user, Separation $separation): bool
    {
        return $this->view($user, $separation) && ($this->access->isSelf($user, $separation->employee) || $this->access->inHrScope($user, $separation->employee));
    }
}
