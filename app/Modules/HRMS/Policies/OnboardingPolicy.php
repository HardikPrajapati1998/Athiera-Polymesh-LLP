<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Support\EmployeeAccess;
use Illuminate\Database\Eloquent\Model;

class OnboardingPolicy extends HrmsResourcePolicy
{
    public function __construct(private EmployeeAccess $access) {}

    protected function resource(): string
    {
        return 'onboarding';
    }

    protected function inScope(User $user, Model $model): bool
    {
        return $this->access->canSee($user, $model->employee);
    }
}
