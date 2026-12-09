<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Database\Eloquent\Model;

class JobRequisitionPolicy extends HrmsResourcePolicy
{
    public function __construct(protected HrmsAccessScope $scope) {}

    protected function resource(): string
    {
        return 'job-requisitions';
    }

    protected function inScope(User $user, Model $model): bool
    {
        return $this->scope->allows($user, $model->company_id, $model->branch_id);
    }

    public function approve(User $user, Model $model): bool
    {
        return $user->hasPermissionTo('hrms.job-requisitions.approve') && $this->inScope($user, $model);
    }

    public function reject(User $user, Model $model): bool
    {
        return $user->hasPermissionTo('hrms.job-requisitions.reject') && $this->inScope($user, $model);
    }
}
