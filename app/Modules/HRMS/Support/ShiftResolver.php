<?php

namespace App\Modules\HRMS\Support;

use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeShift;
use App\Modules\HRMS\Models\Roster;
use App\Modules\HRMS\Models\Shift;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Works out which shift applies to an employee on a date.
 * Precedence: approved roster entry, then the latest covering assignment, then the employee's own shift, then the company default.
 */
class ShiftResolver
{
    public function __construct(private AttendanceCalculator $calculator) {}

    public function forDate(Employee $employee, CarbonInterface $date): ?Shift
    {
        return $this->range($employee, $date, $date)[$date->toDateString()]['shift'];
    }

    /**
     * @return array<string, array{shift: Shift|null, off: bool, source: string}>
     */
    public function range(Employee $employee, CarbonInterface $from, CarbonInterface $to): array
    {
        $assignments = EmployeeShift::query()->where('employee_id', $employee->getKey())
            ->whereDate('effective_from', '<=', $to->toDateString())->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from->toDateString()))
            ->orderBy('effective_from')->orderBy('id')->get();
        $rosters = Roster::query()->where('employee_id', $employee->getKey())->where('status', 'approved')
            ->whereDate('roster_date', '>=', $from->toDateString())->whereDate('roster_date', '<=', $to->toDateString())->get()
            ->keyBy(fn (Roster $roster): string => $roster->roster_date->toDateString());
        $ids = $assignments->pluck('shift_id')->merge($rosters->pluck('shift_id'))->push($employee->shift_id)->filter()->unique();
        $shifts = Shift::query()->whereIn('id', $ids)->get()->keyBy('id');
        $fallback = ($employee->shift_id ? $shifts->get($employee->shift_id) : null)
            ?? Shift::query()->where('company_id', $employee->company_id)->where('is_default', true)->where('is_active', true)->first();
        $map = [];

        for ($day = Carbon::parse($from->toDateString()); $day->lte($to); $day->addDay()) {
            $key = $day->toDateString();
            $roster = $rosters->get($key);

            if ($roster !== null) {
                $shift = $roster->shift_id ? $shifts->get($roster->shift_id) : null;
                $map[$key] = ['shift' => $roster->is_off ? null : $shift, 'off' => $roster->is_off, 'source' => 'roster'];

                continue;
            }

            $assigned = $assignments->filter(fn (EmployeeShift $item): bool => $item->effective_from->lte($day) && ($item->effective_to === null || $item->effective_to->gte($day)))->last();
            $shift = $assigned ? $shifts->get($assigned->shift_id) : $fallback;
            $map[$key] = ['shift' => $shift, 'off' => $this->calculator->isWeeklyOff($shift, $day), 'source' => $assigned ? 'assignment' : 'default'];
        }

        return $map;
    }
}
