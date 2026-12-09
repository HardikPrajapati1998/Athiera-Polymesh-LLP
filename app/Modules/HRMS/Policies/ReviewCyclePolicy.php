<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Database\Eloquent\Model;

class ReviewCyclePolicy extends HrmsResourcePolicy
{
    public function __construct(protected HrmsAccessScope $scope) {}

    protected function resource(): string
    {
        return 'performance-cycles';
    }

    protected function inScope(User $user, Model $model): bool
    {
        return $this->scope->allows($user, $model->company_id);
    }

    public function launch(User $user, Model $model): bool
    {
        return $user->hasPermissionTo('hrms.performance-cycles.launch') && $this->inScope($user, $model);
    }

    public function close(User $user, Model $model): bool
    {
        return $user->hasPermissionTo('hrms.performance-cycles.close') && $this->inScope($user, $model);
    }
}
