<?php

namespace App\Modules\HRMS\Support;

use App\Modules\HRMS\Models\Employee;
use Carbon\CarbonInterface;

/**
 * Tells attendance whether an employee is on approved leave. The Leave module replaces the default binding.
 */
interface LeaveDayResolver
{
    /** Leave type name when the employee is on approved leave that day, otherwise null. */
    public function leaveOn(Employee $employee, CarbonInterface $date): ?string;
}
