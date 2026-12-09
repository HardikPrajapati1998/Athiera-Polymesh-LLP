<?php

namespace App\Modules\HRMS\Support;

use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\LeaveApplication;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Attendance asks this whether a day is covered by approved leave.
 */
class ApprovedLeaveResolver implements LeaveDayResolver
{
    /** @var array<int, Collection<int, LeaveApplication>> */
    private array $cache = [];

    public function leaveOn(Employee $employee, CarbonInterface $date): ?string
    {
        $applications = $this->cache[$employee->getKey()] ??= LeaveApplication::query()->with('leaveType:id,name')
            ->where('employee_id', $employee->getKey())->where('status', 'approved')->whereDate('to_date', '>=', now()->subYears(2)->toDateString())->get();
        $match = $applications->first(fn (LeaveApplication $application): bool => $application->from_date->lte($date) && $application->to_date->gte($date->copy()->startOfDay()));

        return $match?->leaveType?->name;
    }
}
