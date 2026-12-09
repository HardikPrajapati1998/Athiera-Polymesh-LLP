<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\ShiftChangeRequest;
use App\Modules\HRMS\Support\EmployeeAccess;

class ShiftChangeRequestPolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.shift-requests.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.shift-requests.create');
    }

    public function approve(User $user, ShiftChangeRequest $model): bool
    {
        return $user->hasPermissionTo('hrms.shift-requests.approve') && $this->access->canSee($user, $model->employee);
    }

    public function reject(User $user, ShiftChangeRequest $model): bool
    {
        return $user->hasPermissionTo('hrms.shift-requests.reject') && $this->access->canSee($user, $model->employee);
    }

    public function cancel(User $user, ShiftChangeRequest $model): bool
    {
        return $this->access->isSelf($user, $model->employee);
    }
}
