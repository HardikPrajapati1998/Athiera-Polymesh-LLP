<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;

class EmployeeSalaryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.salary.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.salary.manage');
    }
}
