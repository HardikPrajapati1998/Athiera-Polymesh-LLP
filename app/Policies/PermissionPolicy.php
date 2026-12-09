<?php

namespace App\Policies;

use App\Models\Permission;
use App\Models\User;

class PermissionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('core.permissions.view');
    }

    public function view(User $user, Permission $permission): bool
    {
        return $user->hasPermissionTo('core.permissions.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('core.permissions.create');
    }

    public function update(User $user, Permission $permission): bool
    {
        return $user->hasPermissionTo('core.permissions.update');
    }

    public function deactivate(User $user, Permission $permission): bool
    {
        return ! str_starts_with($permission->code, 'core.') && $user->hasPermissionTo('core.permissions.deactivate');
    }
}
