<?php

namespace App\Modules\HRMS\Support;

use App\Modules\HRMS\Models\Shift;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Pure attendance maths: shift window, grace, break, worked time, late/early/overtime and day status.
 */
class AttendanceCalculator
{
    public const DEFAULT_WEEKLY_OFFS = [0];

    /**
     * Shift start/end for an attendance date; an end time at or before the start rolls into the next day.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public function window(?Shift $shift, CarbonInterface $date): ?array
    {
        if ($shift === null) {
            return null;
        }

        $start = Carbon::parse($date->toDateString().' '.$shift->start_time);
        $end = Carbon::parse($date->toDateString().' '.$shift->end_time);

        return [$start, $end->lessThanOrEqualTo($start) ? $end->addDay() : $end];
    }

    /**
     * @return array{status: string, late_minutes: int, early_minutes: int, worked_minutes: int, overtime_minutes: int}
     */
    public function calculate(?Shift $shift, CarbonInterface $date, CarbonInterface $checkIn, ?CarbonInterface $checkOut): array
    {
        $grace = $shift->grace_minutes ?? 0;
        $break = $shift->break_minutes ?? 0;
        $full = $shift->full_day_minutes ?? 480;
        $half = $shift->half_day_minutes ?? 240;
        $overtimeAfter = $shift->overtime_after_minutes ?? 30;
        $window = $this->window($shift, $date);

        $late = $window !== null && $checkIn->greaterThan($window[0]->copy()->addMinutes($grace)) ? (int) $window[0]->diffInMinutes($checkIn, true) : 0;

        if ($checkOut === null) {
            return ['status' => 'incomplete', 'late_minutes' => $late, 'early_minutes' => 0, 'worked_minutes' => 0, 'overtime_minutes' => 0];
        }

        $gross = (int) $checkIn->diffInMinutes($checkOut, true);
        $worked = max(0, $gross > intdiv($full, 2) ? $gross - $break : $gross);
        $early = $window !== null && $checkOut->lessThan($window[1]->copy()->subMinutes($grace)) ? (int) $checkOut->diffInMinutes($window[1], true) : 0;
        $extra = $worked - $full;

        return [
            'status' => $worked >= $full ? 'present' : ($worked >= $half ? 'half_day' : 'absent'),
            'late_minutes' => $late,
            'early_minutes' => $early,
            'worked_minutes' => $worked,
            'overtime_minutes' => $overtimeAfter > 0 && $extra >= $overtimeAfter ? $extra : 0,
        ];
    }

    public function isWeeklyOff(?Shift $shift, CarbonInterface $date): bool
    {
        return in_array($date->dayOfWeek, $shift?->weekly_offs ?? self::DEFAULT_WEEKLY_OFFS, true);
    }
}
