<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\Payslip;
use App\Modules\HRMS\Support\EmployeeAccess;

class PayslipPolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.payslips.view');
    }

    public function view(User $user, Payslip $payslip): bool
    {
        return $this->viewAny($user) && $this->canReach($user, $payslip);
    }

    public function download(User $user, Payslip $payslip): bool
    {
        return $user->hasPermissionTo('hrms.payslips.download') && $this->canReach($user, $payslip);
    }

    private function canReach(User $user, Payslip $payslip): bool
    {
        if ($this->access->isSelf($user, $payslip->employee)) {
            return true;
        }

        return ($user->hasPermissionTo('hrms.payroll.view') || $user->hasPermissionTo('hrms.salary.view')) && $this->access->inHrScope($user, $payslip->employee);
    }
}
