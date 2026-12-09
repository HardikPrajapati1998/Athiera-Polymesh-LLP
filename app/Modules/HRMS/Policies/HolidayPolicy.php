<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Database\Eloquent\Model;

class HolidayPolicy extends HrmsResourcePolicy
{
    public function __construct(protected HrmsAccessScope $scope) {}

    protected function resource(): string
    {
        return 'holidays';
    }

    protected function inScope(User $user, Model $model): bool
    {
        return $this->scope->allows($user, $model->company_id, $model->branch_id);
    }
}
