<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Permission + data-scope policy shared by HRMS master data.
 */
abstract class HrmsResourcePolicy
{
    /** Permission resource segment, e.g. "companies" for hrms.companies.view. */
    abstract protected function resource(): string;

    abstract protected function inScope(User $user, Model $model): bool;

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo("hrms.{$this->resource()}.view");
    }

    public function view(User $user, Model $model): bool
    {
        return $this->viewAny($user) && $this->inScope($user, $model);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo("hrms.{$this->resource()}.create");
    }

    public function update(User $user, Model $model): bool
    {
        return $user->hasPermissionTo("hrms.{$this->resource()}.update") && $this->inScope($user, $model);
    }

    public function delete(User $user, Model $model): bool
    {
        return $user->hasPermissionTo("hrms.{$this->resource()}.delete") && $this->inScope($user, $model);
    }
}
