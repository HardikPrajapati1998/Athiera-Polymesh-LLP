<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class EmployeeGradePolicy extends HrmsResourcePolicy
{
    protected function resource(): string
    {
        return 'grades';
    }

    protected function inScope(User $user, Model $model): bool
    {
        return true;
    }
}
