<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\Attendance;
use App\Modules\HRMS\Support\EmployeeAccess;

class AttendancePolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.attendance.view');
    }

    public function view(User $user, Attendance $attendance): bool
    {
        return $this->viewAny($user) && $this->access->canSee($user, $attendance->employee);
    }

    public function export(User $user): bool
    {
        return $user->hasPermissionTo('hrms.attendance.export') && $user->hasPermissionTo('hrms.attendance.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.attendance.create');
    }

    public function update(User $user, Attendance $attendance): bool
    {
        return $user->hasPermissionTo('hrms.attendance.update') && $this->access->canSee($user, $attendance->employee);
    }

    public function delete(User $user, Attendance $attendance): bool
    {
        return $user->hasPermissionTo('hrms.attendance.delete') && $this->access->inHrScope($user, $attendance->employee);
    }

    public function approve(User $user, Attendance $attendance): bool
    {
        return $user->hasPermissionTo('hrms.attendance.approve') && $this->access->canSee($user, $attendance->employee);
    }

    public function reject(User $user, Attendance $attendance): bool
    {
        return $user->hasPermissionTo('hrms.attendance.reject') && $this->access->canSee($user, $attendance->employee);
    }
}
