<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Support\EmployeeAccess;

class LeaveBalancePolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.leave-balances.view');
    }

    public function viewFor(User $user, Employee $employee): bool
    {
        return $this->viewAny($user) && $this->access->canSee($user, $employee);
    }

    public function manage(User $user): bool
    {
        return $user->hasPermissionTo('hrms.leave-balances.manage');
    }

    public function manageFor(User $user, Employee $employee): bool
    {
        return $this->manage($user) && $this->access->inHrScope($user, $employee);
    }
}
