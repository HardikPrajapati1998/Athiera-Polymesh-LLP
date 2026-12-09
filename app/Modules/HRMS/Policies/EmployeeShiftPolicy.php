<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\EmployeeShift;
use App\Modules\HRMS\Support\EmployeeAccess;

class EmployeeShiftPolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.shifts.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.shifts.update');
    }

    public function view(User $user, EmployeeShift $model): bool
    {
        return $user->hasPermissionTo('hrms.shifts.view') && $this->access->canSee($user, $model->employee);
    }

    public function delete(User $user, EmployeeShift $model): bool
    {
        return $user->hasPermissionTo('hrms.shifts.update') && $this->access->inHrScope($user, $model->employee);
    }
}
