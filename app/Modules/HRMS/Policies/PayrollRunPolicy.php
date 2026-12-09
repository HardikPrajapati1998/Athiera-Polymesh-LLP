<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\PayrollRun;
use App\Modules\HRMS\Support\HrmsAccessScope;

class PayrollRunPolicy
{
    public function __construct(private HrmsAccessScope $scope) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.payroll.view');
    }

    public function view(User $user, PayrollRun $run): bool
    {
        return $this->viewAny($user) && $this->inScope($user, $run);
    }

    public function create(User $user, ?PayrollRun $run = null): bool
    {
        return $user->hasPermissionTo('hrms.payroll.create') && $this->inScope($user, $run);
    }

    public function update(User $user, ?PayrollRun $run = null): bool
    {
        return $user->hasPermissionTo('hrms.payroll.update') && $this->inScope($user, $run);
    }

    public function approve(User $user, ?PayrollRun $run = null): bool
    {
        return $user->hasPermissionTo('hrms.payroll.approve') && $this->inScope($user, $run);
    }

    public function process(User $user, ?PayrollRun $run = null): bool
    {
        return $user->hasPermissionTo('hrms.payroll.process') && $this->inScope($user, $run);
    }

    public function lock(User $user, ?PayrollRun $run = null): bool
    {
        return $user->hasPermissionTo('hrms.payroll.lock') && $this->inScope($user, $run);
    }

    public function export(User $user, ?PayrollRun $run = null): bool
    {
        return $user->hasPermissionTo('hrms.payroll.export') && $this->inScope($user, $run);
    }

    public function delete(User $user, PayrollRun $run): bool
    {
        return $this->update($user, $run);
    }

    private function inScope(User $user, ?PayrollRun $run): bool
    {
        return $run === null || $this->scope->allows($user, $run->company_id);
    }
}
