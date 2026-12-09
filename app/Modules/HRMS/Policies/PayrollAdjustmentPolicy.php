<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;

class PayrollAdjustmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.salary.view') || $user->hasPermissionTo('hrms.payroll.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.salary.manage');
    }

    public function update(User $user, mixed $model = null): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, mixed $model = null): bool
    {
        return $this->create($user);
    }
}
