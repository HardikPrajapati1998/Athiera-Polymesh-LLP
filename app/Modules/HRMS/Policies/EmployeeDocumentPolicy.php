<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\EmployeeDocument;
use App\Modules\HRMS\Support\EmployeeAccess;

class EmployeeDocumentPolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.documents.view');
    }

    public function view(User $user, EmployeeDocument $record): bool
    {
        return $this->viewAny($user) && $this->access->canSee($user, $record->employee);
    }

    public function verify(User $user, EmployeeDocument $record): bool
    {
        return $user->hasPermissionTo('hrms.documents.verify') && $this->access->inHrScope($user, $record->employee);
    }

    public function renew(User $user, EmployeeDocument $record): bool
    {
        return $user->hasPermissionTo('hrms.documents.create') && ($this->access->isSelf($user, $record->employee) || $this->access->inHrScope($user, $record->employee));
    }
}
