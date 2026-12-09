<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Database\Eloquent\Model;

class CandidatePolicy extends HrmsResourcePolicy
{
    public function __construct(protected HrmsAccessScope $scope) {}

    protected function resource(): string
    {
        return 'candidates';
    }

    protected function inScope(User $user, Model $model): bool
    {
        return $this->scope->allows($user, $model->company_id);
    }

    public function export(User $user): bool
    {
        return $user->hasPermissionTo('hrms.candidates.export') && $user->hasPermissionTo('hrms.candidates.view');
    }

    public function convert(User $user, Model $model): bool
    {
        return $user->hasPermissionTo('hrms.candidates.convert') && $this->inScope($user, $model);
    }
}
