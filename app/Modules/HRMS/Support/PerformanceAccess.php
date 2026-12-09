<?php

namespace App\Modules\HRMS\Support;

use App\Core\Access\PermissionService;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;

/**
 * Who may manage (set goals for, review, coach) an employee: their reporting line, or HR with approval rights.
 */
class PerformanceAccess
{
    public function __construct(private EmployeeAccess $access, private PermissionService $permissions) {}

    public function manages(User $actor, Employee $employee): bool
    {
        if ($this->permissions->isSuperAdministrator($actor)) {
            return true;
        }

        if ($this->access->isSelf($actor, $employee) || ! $actor->hasPermissionTo('hrms.performance.update')) {
            return false;
        }

        $me = $this->access->currentEmployee($actor);

        if ($me !== null && in_array($employee->getKey(), $this->access->teamIds($me), true)) {
            return true;
        }

        return $actor->hasPermissionTo('hrms.performance.approve') && $this->access->inHrScope($actor, $employee);
    }
}
