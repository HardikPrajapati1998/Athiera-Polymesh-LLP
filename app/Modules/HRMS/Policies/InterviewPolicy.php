<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\CandidateInterview;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Database\Eloquent\Model;

class InterviewPolicy extends HrmsResourcePolicy
{
    public function __construct(protected HrmsAccessScope $scope, private EmployeeAccess $access) {}

    protected function resource(): string
    {
        return 'interviews';
    }

    protected function inScope(User $user, Model $model): bool
    {
        return $this->scope->allows($user, $model->candidate->company_id);
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.interviews.view') || $this->access->currentEmployee($user) !== null;
    }

    public function view(User $user, Model $model): bool
    {
        return $this->isInterviewer($user, $model) || parent::view($user, $model);
    }

    public function feedback(User $user, CandidateInterview $interview): bool
    {
        return $this->isInterviewer($user, $interview) || $this->update($user, $interview);
    }

    private function isInterviewer(User $user, Model $interview): bool
    {
        $employee = $this->access->currentEmployee($user);

        return $employee !== null && $interview->interviewer_id === $employee->getKey();
    }
}
