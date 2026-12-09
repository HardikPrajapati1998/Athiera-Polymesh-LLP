<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Support\EmployeeAccess;

class EmployeePolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.employees.view');
    }

    public function view(User $user, Employee $employee): bool
    {
        return $this->access->isSelf($user, $employee)
            || ($user->hasPermissionTo('hrms.employees.view') && $this->access->canSee($user, $employee));
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.employees.create');
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->hasPermissionTo('hrms.employees.update') && $this->access->inHrScope($user, $employee);
    }

    public function delete(User $user, Employee $employee): bool
    {
        return $user->hasPermissionTo('hrms.employees.delete') && $this->access->inHrScope($user, $employee);
    }

    public function viewBank(User $user, Employee $employee): bool
    {
        return $this->access->isSelf($user, $employee)
            || ($user->hasPermissionTo('hrms.employees.view-bank') && $this->access->canSee($user, $employee));
    }

    public function viewIdentity(User $user, Employee $employee): bool
    {
        return $this->access->isSelf($user, $employee)
            || ($user->hasPermissionTo('hrms.employees.view-identity') && $this->access->canSee($user, $employee));
    }

    public function viewCompensation(User $user, Employee $employee): bool
    {
        return $user->hasPermissionTo('hrms.salary.view') && $this->access->canSee($user, $employee);
    }

    public function viewDocuments(User $user, Employee $employee): bool
    {
        return $this->access->isSelf($user, $employee)
            ? $user->hasPermissionTo('hrms.documents.view') || $user->hasPermissionTo('hrms.profile.view')
            : $user->hasPermissionTo('hrms.documents.view') && $this->access->canSee($user, $employee);
    }

    public function downloadDocuments(User $user, Employee $employee): bool
    {
        return $this->access->isSelf($user, $employee)
            ? $user->hasPermissionTo('hrms.documents.download') || $user->hasPermissionTo('hrms.profile.view')
            : $user->hasPermissionTo('hrms.documents.download') && $this->access->canSee($user, $employee);
    }

    public function manageDocuments(User $user, Employee $employee): bool
    {
        return $user->hasPermissionTo('hrms.documents.create') && ($this->access->isSelf($user, $employee) || $this->access->inHrScope($user, $employee));
    }

    public function createLogin(User $user, Employee $employee): bool
    {
        return $user->hasPermissionTo('hrms.employees.create-login')
            && $user->hasPermissionTo('core.users.create')
            && $user->hasPermissionTo('core.users.assign-access')
            && $this->access->inHrScope($user, $employee);
    }
}
