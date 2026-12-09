<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\AttendanceCorrection;
use App\Modules\HRMS\Support\EmployeeAccess;

class AttendanceCorrectionPolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.attendance-corrections.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.attendance-corrections.create');
    }

    public function approve(User $user, AttendanceCorrection $correction): bool
    {
        return $user->hasPermissionTo('hrms.attendance-corrections.approve') && $this->access->canSee($user, $correction->employee);
    }

    public function reject(User $user, AttendanceCorrection $correction): bool
    {
        return $user->hasPermissionTo('hrms.attendance-corrections.reject') && $this->access->canSee($user, $correction->employee);
    }
}
