<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('core.users.view');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, User $subject): bool
    {
        return $user->hasPermissionTo('core.users.view') || ($user->is($subject) && $user->is_active);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('core.users.create');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, User $subject): bool
    {
        return $user->hasPermissionTo('core.users.update');
    }

    public function activate(User $user, User $subject): bool
    {
        return ! $subject->is_active && $user->hasPermissionTo('core.users.activate');
    }

    public function deactivate(User $user, User $subject): bool
    {
        return ! $user->is($subject) && $subject->is_active && $user->hasPermissionTo('core.users.deactivate');
    }

    public function assignAccess(User $user, User $subject): bool
    {
        return ! $user->is($subject) && $user->hasPermissionTo('core.users.assign-access');
    }

    public function loginHistory(User $user, User $subject): bool
    {
        return $user->hasPermissionTo('core.users.login-history');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, User $model): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, User $model): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }
}
