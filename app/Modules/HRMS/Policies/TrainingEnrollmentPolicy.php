<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\TrainingEnrollment;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\HrmsAccessScope;

class TrainingEnrollmentPolicy
{
    public function __construct(private EmployeeAccess $access, private HrmsAccessScope $scope) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.training.view');
    }

    public function view(User $user, TrainingEnrollment $enrollment): bool
    {
        return $this->viewAny($user) && $this->access->canSee($user, $enrollment->employee);
    }

    /** Self enrollment (create) or nominating a team member (update); the service checks each target. */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.training.create') || $user->hasPermissionTo('hrms.training.update');
    }

    public function cancel(User $user, TrainingEnrollment $enrollment): bool
    {
        return ($this->access->isSelf($user, $enrollment->employee) && $user->hasPermissionTo('hrms.training.create'))
            || ($user->hasPermissionTo('hrms.training.update') && $this->access->canSee($user, $enrollment->employee));
    }

    public function complete(User $user, TrainingEnrollment $enrollment): bool
    {
        return $user->hasPermissionTo('hrms.training.update') && $this->scope->allows($user, $enrollment->program->company_id);
    }

    public function feedback(User $user, TrainingEnrollment $enrollment): bool
    {
        return $user->hasPermissionTo('hrms.training.create') && $this->access->isSelf($user, $enrollment->employee);
    }
}
