<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Database\Eloquent\Model;

class StatutoryPolicyPolicy extends HrmsResourcePolicy
{
    public function __construct(protected HrmsAccessScope $scope) {}

    protected function resource(): string
    {
        return 'salary';
    }

    protected function inScope(User $user, Model $model): bool
    {
        return $this->scope->allows($user, $model->company_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.salary.manage');
    }

    public function update(User $user, Model $model): bool
    {
        return $user->hasPermissionTo('hrms.salary.manage') && $this->inScope($user, $model);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->update($user, $model);
    }
}
