<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('core.roles.view') || $user->hasPermissionTo('core.users.assign-access');
    }

    public function view(User $user, Role $role): bool
    {
        return $user->hasPermissionTo('core.roles.view') || $user->hasPermissionTo('core.users.assign-access');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('core.roles.create');
    }

    public function update(User $user, Role $role): bool
    {
        return ! $role->is_system && $user->hasPermissionTo('core.roles.update');
    }

    public function delete(User $user, Role $role): bool
    {
        return ! $role->is_system && $role->users()->doesntExist() && $user->hasPermissionTo('core.roles.delete');
    }

    public function assignPermissions(User $user): bool
    {
        return $user->hasPermissionTo('core.roles.assign-permissions')
            && $user->hasPermissionTo('core.modules.view');
    }

    public function assignUsers(User $user, Role $role): bool
    {
        return $role->is_active && $user->hasPermissionTo('core.users.assign-access');
    }
}
