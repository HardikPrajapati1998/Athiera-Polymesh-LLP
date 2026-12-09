<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\TrainingProgram;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Database\Eloquent\Model;

class TrainingProgramPolicy extends HrmsResourcePolicy
{
    public function __construct(protected HrmsAccessScope $scope, private EmployeeAccess $access) {}

    protected function resource(): string
    {
        return 'training-programs';
    }

    protected function inScope(User $user, Model $model): bool
    {
        return $this->scope->allows($user, $model->company_id);
    }

    /** Employees see published programs of their own company in addition to what HR scope allows. */
    public function view(User $user, Model $model): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return $this->inScope($user, $model)
            || ($model->company_id === $this->access->currentEmployee($user)?->company_id && in_array($model->status, ['published', 'completed'], true));
    }

    public function publish(User $user, TrainingProgram $program): bool
    {
        return $user->hasPermissionTo('hrms.training-programs.publish') && $this->inScope($user, $program);
    }

    public function close(User $user, TrainingProgram $program): bool
    {
        return $user->hasPermissionTo('hrms.training-programs.close') && $this->inScope($user, $program);
    }

    /** Attendance, outcomes and feedback summaries belong to HR within its company scope. */
    public function manage(User $user, TrainingProgram $program): bool
    {
        return $user->hasPermissionTo('hrms.training.update') && $this->inScope($user, $program);
    }
}
