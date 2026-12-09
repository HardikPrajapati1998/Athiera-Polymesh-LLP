<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\LeaveApplication;
use App\Modules\HRMS\Support\EmployeeAccess;

class LeaveApplicationPolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.leave-applications.view');
    }

    public function view(User $user, LeaveApplication $application): bool
    {
        return $this->viewAny($user) && $this->access->canSee($user, $application->employee);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.leave-applications.create');
    }

    public function attach(User $user, LeaveApplication $application): bool
    {
        return $this->access->isSelf($user, $application->employee) && $user->hasPermissionTo('hrms.leave-applications.create');
    }

    public function approve(User $user, LeaveApplication $application): bool
    {
        return $user->hasPermissionTo('hrms.leave-applications.approve') && $this->access->canSee($user, $application->employee);
    }

    public function reject(User $user, LeaveApplication $application): bool
    {
        return $user->hasPermissionTo('hrms.leave-applications.reject') && $this->access->canSee($user, $application->employee);
    }

    public function cancel(User $user, LeaveApplication $application): bool
    {
        return $this->access->isSelf($user, $application->employee)
            || ($user->hasPermissionTo('hrms.leave-applications.update') && $this->access->canSee($user, $application->employee));
    }
}
