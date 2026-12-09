<?php

namespace App\Modules\HRMS\Support;

use App\Modules\HRMS\Models\Employee;
use Carbon\CarbonInterface;

class NullLeaveDayResolver implements LeaveDayResolver
{
    public function leaveOn(Employee $employee, CarbonInterface $date): ?string
    {
        return null;
    }
}
