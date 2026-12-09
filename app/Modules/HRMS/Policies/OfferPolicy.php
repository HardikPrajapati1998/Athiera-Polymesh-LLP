<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Database\Eloquent\Model;

class OfferPolicy extends HrmsResourcePolicy
{
    public function __construct(protected HrmsAccessScope $scope) {}

    protected function resource(): string
    {
        return 'offers';
    }

    protected function inScope(User $user, Model $model): bool
    {
        return $this->scope->allows($user, $model->candidate->company_id);
    }

    public function approve(User $user, Model $model): bool
    {
        return $user->hasPermissionTo('hrms.offers.approve') && $this->inScope($user, $model);
    }

    public function reject(User $user, Model $model): bool
    {
        return $user->hasPermissionTo('hrms.offers.reject') && $this->inScope($user, $model);
    }
}
