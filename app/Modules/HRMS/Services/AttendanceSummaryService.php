<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\Attendance;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Holiday;
use App\Modules\HRMS\Models\Shift;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\LeaveDayResolver;
use App\Modules\HRMS\Support\ShiftResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Monthly attendance: a day is never marked absent unless it is a past working day with no record,
 * no holiday, no weekly off and no approved leave.
 */
class AttendanceSummaryService
{
    public function __construct(
        private EmployeeAccess $access,
        private ShiftResolver $resolver,
        private LeaveDayResolver $leave,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function month(User $user, array $params): array
    {
        $month = Carbon::createFromFormat('Y-m', $params['month'] ?? now()->format('Y-m'))->startOfMonth();
        $query = $this->access->constrain(Employee::query(), $user)->whereIn('status', ['active', 'on_notice'])->where('joining_date', '<=', $month->copy()->endOfMonth());

        foreach (['employee_id' => 'id', 'company_id' => 'company_id', 'department_id' => 'department_id'] as $param => $column) {
            if (filled($params[$param] ?? null)) {
                $query->where($column, $params[$param]);
            }
        }

        if (filled($params['search'] ?? null)) {
            $term = '%'.addcslashes(trim((string) $params['search']), '%_\\').'%';
            $query->where(fn (Builder $nested) => $nested->where('employee_code', 'like', $term)->orWhere('first_name', 'like', $term)->orWhere('last_name', 'like', $term));
        }

        $page = $query->with('department:id,name')->orderBy('first_name')->orderBy('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
        $records = Attendance::query()->whereIn('employee_id', $page->pluck('id'))->whereDate('attendance_date', '>=', $month->toDateString())->whereDate('attendance_date', '<=', $month->copy()->endOfMonth()->toDateString())->get()->groupBy('employee_id');
        $detailed = filled($params['employee_id'] ?? null);

        $rows = $page->getCollection()->map(function (Employee $employee) use ($month, $records, $detailed): array {
            $days = $this->days($employee, $month, $records->get($employee->getKey(), collect()));

            return [
                'id' => $employee->id,
                'employee' => ['id' => $employee->id, 'employee_code' => $employee->employee_code, 'full_name' => $employee->full_name, 'department' => $employee->department?->name],
                'totals' => $this->totals($days),
                ...($detailed ? ['days' => $days->values()->all()] : []),
            ];
        })->values()->all();

        return ['data' => $rows, 'meta' => ['month' => $month->format('Y-m'), 'total' => $page->total(), 'last_page' => $page->lastPage(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage()]];
    }

    /**
     * Totals for one employee and month (used by payroll).
     *
     * @param  list<string>  $unpaidLeaveTypes  names of leave types without pay, which are not payable days
     * @return array<string, int|float>
     */
    public function monthTotals(Employee $employee, Carbon $month, array $unpaidLeaveTypes = []): array
    {
        $month = $month->copy()->startOfMonth();
        $records = Attendance::query()->where('employee_id', $employee->getKey())->whereDate('attendance_date', '>=', $month->toDateString())->whereDate('attendance_date', '<=', $month->copy()->endOfMonth()->toDateString())->get();

        $days = $this->days($employee, $month, $records);
        $totals = $this->totals($days);
        $unpaid = $days->where('status', 'leave')->whereIn('leave_type', $unpaidLeaveTypes)->count();
        $totals['unpaid_leave'] = $unpaid;
        $totals['payable_days'] -= $unpaid;

        return $totals;
    }

    /**
     * @param  Collection<int, Attendance>  $records
     * @return Collection<string, array<string, mixed>>
     */
    public function days(Employee $employee, Carbon $month, Collection $records): Collection
    {
        $shifts = $this->resolver->range($employee, $month->copy()->startOfMonth(), $month->copy()->endOfMonth());
        $holidays = Holiday::query()->where('company_id', $employee->company_id)->where('is_active', true)->whereDate('holiday_date', '>=', $month->toDateString())->whereDate('holiday_date', '<=', $month->copy()->endOfMonth()->toDateString())
            ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $employee->branch_id))->get()->keyBy(fn (Holiday $holiday): string => $holiday->holiday_date->toDateString());
        $byDate = $records->keyBy(fn (Attendance $record): string => $record->attendance_date->toDateString());
        $days = collect();

        for ($day = $month->copy(); $day->month === $month->month; $day->addDay()) {
            $key = $day->toDateString();
            $days[$key] = $this->classify($employee, $day->copy(), $byDate->get($key), $holidays->get($key), $shifts[$key]);
        }

        return $days;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param  array{shift: Shift|null, off: bool, source: string}  $info
     */
    private function classify(Employee $employee, Carbon $date, ?Attendance $record, ?Holiday $holiday, array $info): array
    {
        $workingRoster = $info['source'] === 'roster' && ! $info['off'];
        $dayType = $info['source'] === 'roster' && $info['off'] ? 'weekly_off' : ($holiday !== null && ! $workingRoster ? 'holiday' : ($info['off'] ? 'weekly_off' : 'working'));
        $base = ['date' => $date->toDateString(), 'day_type' => $dayType, 'holiday' => $holiday?->name, 'status' => null, 'late_minutes' => 0, 'early_minutes' => 0, 'worked_minutes' => 0, 'overtime_minutes' => 0, 'check_in_at' => null, 'check_out_at' => null, 'approval_status' => null];

        if ($record !== null && $record->approval_status !== 'rejected') {
            $counted = $record->approval_status === 'approved';

            return [...$base, 'status' => $counted ? $record->status : 'pending_approval', 'late_minutes' => $counted ? $record->late_minutes : 0, 'early_minutes' => $counted ? $record->early_minutes : 0, 'worked_minutes' => $counted ? $record->worked_minutes : 0, 'overtime_minutes' => $counted ? $record->overtime_minutes : 0, 'check_in_at' => $record->check_in_at, 'check_out_at' => $record->check_out_at, 'approval_status' => $record->approval_status];
        }

        if ($date->lt($employee->joining_date->startOfDay())) {
            return [...$base, 'status' => 'not_joined'];
        }

        if ($date->isFuture() && ! $date->isToday()) {
            return [...$base, 'status' => 'upcoming'];
        }

        if ($dayType === 'holiday') {
            return [...$base, 'status' => 'holiday'];
        }

        if ($dayType === 'weekly_off') {
            return [...$base, 'status' => 'weekly_off'];
        }

        if (($leaveType = $this->leave->leaveOn($employee, $date)) !== null) {
            return [...$base, 'status' => 'leave', 'leave_type' => $leaveType];
        }

        return [...$base, 'status' => $date->isFuture() || $date->isToday() ? 'upcoming' : 'absent'];
    }

    /**
     * @param  Collection<string, array<string, mixed>>  $days
     * @return array<string, int|float>
     */
    private function totals(Collection $days): array
    {
        $count = fn (string $status): int => $days->where('status', $status)->count();
        $present = $count('present');
        $half = $count('half_day');

        return [
            'present' => $present, 'half_day' => $half, 'absent' => $count('absent'), 'weekly_off' => $count('weekly_off'), 'holiday' => $count('holiday'), 'leave' => $count('leave'),
            'incomplete' => $count('incomplete'), 'pending_approval' => $count('pending_approval'),
            'late_count' => $days->where('late_minutes', '>', 0)->count(), 'early_count' => $days->where('early_minutes', '>', 0)->count(),
            'worked_minutes' => (int) $days->sum('worked_minutes'), 'overtime_minutes' => (int) $days->sum('overtime_minutes'),
            'payable_days' => $present + $half * 0.5 + $count('weekly_off') + $count('holiday') + $count('leave'),
        ];
    }
}
