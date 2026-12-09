<?php

namespace App\Modules\HRMS\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\HRMS\Models\Attendance;
use App\Modules\HRMS\Models\AttendanceCorrection;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeDocument;
use App\Modules\HRMS\Models\Expense;
use App\Modules\HRMS\Models\Holiday;
use App\Modules\HRMS\Models\JobRequisition;
use App\Modules\HRMS\Models\LeaveApplication;
use App\Modules\HRMS\Models\Separation;
use App\Modules\HRMS\Models\ShiftChangeRequest;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\HrmsAccessScope;
use App\Modules\HRMS\Support\ShiftResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard figures. Everything is computed from live records and limited to what the user may see:
 * organisation widgets need hrms.employees.view and are scoped to the user's employees; approval counts need the matching permission.
 */
class DashboardService
{
    private const EXPECTED_LIMIT = 5000;

    public function __construct(
        private EmployeeAccess $access,
        private HrmsAccessScope $scope,
        private ShiftResolver $shifts,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(User $user): array
    {
        $result = ['generated_at' => now()->toIso8601String(), 'me' => $this->personal($user), 'organization' => null];

        if ($user->hasPermissionTo('hrms.employees.view')) {
            $result['organization'] = $this->organization($user);
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function personal(User $user): array
    {
        $me = $this->access->currentEmployee($user);

        if ($me === null) {
            return ['employee' => null];
        }

        $today = Attendance::query()->where('employee_id', $me->getKey())->whereDate('attendance_date', today())->first();

        return [
            'employee' => ['id' => $me->getKey(), 'employee_code' => $me->employee_code, 'full_name' => $me->full_name],
            'today' => $today === null ? null : ['status' => $today->status, 'check_in_at' => $today->check_in_at?->toIso8601String(), 'check_out_at' => $today->check_out_at?->toIso8601String()],
            'pending_leave' => LeaveApplication::query()->where('employee_id', $me->getKey())->where('status', 'pending')->count(),
            'pending_expenses' => Expense::query()->where('employee_id', $me->getKey())->where('status', 'submitted')->count(),
            'upcoming_holidays' => Holiday::query()->where('company_id', $me->company_id)->where('is_active', true)->whereDate('holiday_date', '>=', today())
                ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $me->branch_id))->orderBy('holiday_date')->limit(3)->get(['name', 'holiday_date'])
                ->map(fn (Holiday $holiday): array => ['name' => $holiday->name, 'date' => $holiday->holiday_date->toDateString()])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function organization(User $user): array
    {
        $employees = fn (): Builder => $this->access->constrain(Employee::query(), $user);
        $ids = fn (): Builder => $employees()->select('hrms_employees.id');
        $statusCounts = $employees()->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
        $present = Attendance::query()->whereDate('attendance_date', today())->where('approval_status', '!=', 'rejected')->whereIn('status', ['present', 'half_day', 'incomplete'])->whereIn('employee_id', $ids())->distinct()->count('employee_id');
        $onLeave = LeaveApplication::query()->where('status', 'approved')->whereDate('from_date', '<=', today())->whereDate('to_date', '>=', today())->whereIn('employee_id', $ids())->distinct()->count('employee_id');

        return [
            'cards' => [
                'total_employees' => (int) $statusCounts->sum(),
                'active_employees' => (int) ($statusCounts['active'] ?? 0) + (int) ($statusCounts['on_notice'] ?? 0),
                'inactive_employees' => (int) ($statusCounts['inactive'] ?? 0) + (int) ($statusCounts['separated'] ?? 0),
                'new_joinings' => $employees()->whereDate('joining_date', '>=', today()->subDays(30))->count(),
                'on_leave' => $onLeave,
                'present_today' => $present,
                'absent_today' => $this->absentToday($employees()),
                'pending_leave_requests' => $user->hasPermissionTo('hrms.leave-applications.view') ? LeaveApplication::query()->where('status', 'pending')->whereIn('employee_id', $ids())->count() : null,
                'pending_approvals' => array_sum(array_column($this->approvals($user, $ids), 'count')),
            ],
            'approvals' => $this->approvals($user, $ids),
            'birthdays' => $this->upcoming($employees(), 'date_of_birth', false),
            'anniversaries' => $this->upcoming($employees(), 'joining_date', true),
            'headcount_trend' => $this->headcountTrend($employees()),
            'joining_trend' => $this->joiningTrend($employees()),
            'departments' => $this->departments($employees()),
            'status_distribution' => $statusCounts->map(fn ($total, $status): array => ['status' => $status, 'count' => (int) $total])->values()->all(),
            'attendance_summary' => $this->attendanceSummary($ids),
            'leave_statistics' => $this->leaveStatistics($ids),
            'recent_activities' => $this->activities($user),
        ];
    }

    /**
     * Employees expected to work today (not on a holiday or weekly off) who have not been marked present or on leave.
     *
     * @param  Builder<Employee>  $employees
     */
    private function absentToday(Builder $employees): int
    {
        $active = $employees->where('status', 'active')->whereDate('joining_date', '<=', today())->get();

        if ($active->count() > self::EXPECTED_LIMIT) {
            return 0;
        }

        $holidays = Holiday::query()->where('is_active', true)->whereDate('holiday_date', today())->get();
        $recorded = Attendance::query()->whereDate('attendance_date', today())->where('approval_status', '!=', 'rejected')->whereIn('employee_id', $active->pluck('id'))->pluck('employee_id')->flip();
        $leave = LeaveApplication::query()->where('status', 'approved')->whereDate('from_date', '<=', today())->whereDate('to_date', '>=', today())->whereIn('employee_id', $active->pluck('id'))->pluck('employee_id')->flip();

        return $active->filter(fn (Employee $employee): bool => ! $recorded->has($employee->getKey()) && ! $leave->has($employee->getKey())
            && ! $holidays->contains(fn (Holiday $holiday): bool => $holiday->company_id === $employee->company_id && ($holiday->branch_id === null || $holiday->branch_id === $employee->branch_id))
            && $this->worksToday($employee))->count();
    }

    private function worksToday(Employee $employee): bool
    {
        $day = $this->shifts->range($employee, today(), today())[today()->toDateString()] ?? null;

        return $day !== null && $day['shift'] !== null && ! $day['off'];
    }

    /**
     * Items awaiting a decision, each counted only when the user holds the matching permission.
     *
     * @param  callable(): Builder<Employee>  $ids
     * @return list<array{key: string, label: string, count: int}>
     */
    private function approvals(User $user, callable $ids): array
    {
        $items = [];
        $add = function (string $key, string $label, string $permission, callable $count) use (&$items, $user): void {
            if ($user->hasPermissionTo($permission)) {
                $items[] = ['key' => $key, 'label' => $label, 'count' => (int) $count()];
            }
        };

        $add('leave', 'Leave requests', 'hrms.leave-applications.approve', fn () => LeaveApplication::query()->where('status', 'pending')->whereIn('employee_id', $ids())->count());
        $add('expenses', 'Expense claims', 'hrms.expenses.approve', fn () => Expense::query()->where('status', 'submitted')->whereIn('employee_id', $ids())->count());
        $add('attendance', 'Attendance corrections', 'hrms.attendance-corrections.approve', fn () => AttendanceCorrection::query()->where('status', 'pending')->whereIn('employee_id', $ids())->count());
        $add('shifts', 'Shift change requests', 'hrms.shift-requests.approve', fn () => ShiftChangeRequest::query()->where('status', 'pending')->whereIn('employee_id', $ids())->count());
        $add('requisitions', 'Job requisitions', 'hrms.job-requisitions.approve', fn () => $this->scope->constrain(JobRequisition::query()->where('status', 'pending_approval'), $user, 'company_id')->count());
        $add('separations', 'Separations', 'hrms.separation.approve', fn () => Separation::query()->where('status', 'submitted')->whereIn('employee_id', $ids())->count());
        $add('documents', 'Documents to verify', 'hrms.documents.verify', fn () => EmployeeDocument::query()->where('status', 'pending')->where('is_current', true)->whereIn('employee_id', $ids())->count());

        return $items;
    }

    /**
     * People whose birthday or work anniversary falls in the next 30 days, soonest first.
     *
     * @param  Builder<Employee>  $employees
     * @return list<array<string, mixed>>
     */
    private function upcoming(Builder $employees, string $column, bool $anniversary): array
    {
        $today = today();

        return $employees->whereIn('status', ['active', 'on_notice'])->whereNotNull($column)->get(['id', 'employee_code', 'first_name', 'middle_name', 'last_name', $column])
            ->map(function (Employee $employee) use ($column, $anniversary, $today): ?array {
                $date = $employee->{$column};
                $next = Carbon::create($today->year, $date->month, min($date->day, Carbon::create($today->year, $date->month, 1)->daysInMonth));

                if ($next->lt($today)) {
                    $next = Carbon::create($today->year + 1, $date->month, min($date->day, Carbon::create($today->year + 1, $date->month, 1)->daysInMonth));
                }

                $years = $next->year - $date->year;

                if ($today->diffInDays($next) > 30 || ($anniversary && $years < 1)) {
                    return null;
                }

                return ['employee_id' => $employee->getKey(), 'employee_code' => $employee->employee_code, 'full_name' => $employee->full_name, 'date' => $next->toDateString(), 'in_days' => (int) $today->diffInDays($next), 'years' => $anniversary ? $years : null];
            })->filter()->sortBy('in_days')->values()->take(10)->all();
    }

    /**
     * Employees on the payroll at each month end for the last 12 months (joined, minus those whose separation had completed).
     *
     * @param  Builder<Employee>  $employees
     * @return list<array{month: string, count: int}>
     */
    private function headcountTrend(Builder $employees): array
    {
        $rows = $employees->get(['id', 'joining_date']);
        $left = Separation::query()->where('status', 'completed')->whereIn('employee_id', $rows->pluck('id'))->pluck('approved_last_day', 'employee_id');
        $trend = [];

        for ($offset = 11; $offset >= 0; $offset--) {
            $end = today()->copy()->subMonthsNoOverflow($offset)->endOfMonth();
            $count = $rows->filter(fn (Employee $employee): bool => $employee->joining_date->lte($end) && ! ($left->has($employee->getKey()) && Carbon::parse($left[$employee->getKey()])->lte($end)))->count();
            $trend[] = ['month' => $end->format('Y-m'), 'count' => $count];
        }

        return $trend;
    }

    /**
     * @param  Builder<Employee>  $employees
     * @return list<array{month: string, count: int}>
     */
    private function joiningTrend(Builder $employees): array
    {
        $from = today()->copy()->subMonthsNoOverflow(11)->startOfMonth();
        $dates = $employees->whereDate('joining_date', '>=', $from->toDateString())->pluck('joining_date');
        $trend = [];

        for ($offset = 11; $offset >= 0; $offset--) {
            $month = today()->copy()->subMonthsNoOverflow($offset)->format('Y-m');
            $trend[] = ['month' => $month, 'count' => $dates->filter(fn ($date): bool => $date->format('Y-m') === $month)->count()];
        }

        return $trend;
    }

    /**
     * @param  Builder<Employee>  $employees
     * @return list<array{name: string, count: int}>
     */
    private function departments(Builder $employees): array
    {
        return $employees->whereIn('status', ['active', 'on_notice'])->select('department_id', DB::raw('count(*) as total'))->groupBy('department_id')->with('department:id,name')->get()
            ->map(fn (Employee $row): array => ['name' => $row->department?->name ?? 'Unassigned', 'count' => (int) $row->total])->sortByDesc('count')->values()->all();
    }

    /**
     * @param  callable(): Builder<Employee>  $ids
     * @return array<string, int>
     */
    private function attendanceSummary(callable $ids): array
    {
        $rows = Attendance::query()->whereDate('attendance_date', '>=', today()->startOfMonth())->whereDate('attendance_date', '<=', today())->where('approval_status', '!=', 'rejected')
            ->whereIn('employee_id', $ids())->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');

        return ['present' => (int) ($rows['present'] ?? 0), 'half_day' => (int) ($rows['half_day'] ?? 0), 'absent' => (int) ($rows['absent'] ?? 0), 'incomplete' => (int) ($rows['incomplete'] ?? 0)];
    }

    /**
     * @param  callable(): Builder<Employee>  $ids
     * @return array{by_type: list<array{name: string, days: float}>, requests: array<string, int>}
     */
    private function leaveStatistics(callable $ids): array
    {
        $base = fn (): Builder => LeaveApplication::query()->whereDate('from_date', '>=', today()->startOfMonth())->whereDate('from_date', '<=', today()->endOfMonth())->whereIn('employee_id', $ids());

        return [
            'by_type' => $base()->where('status', 'approved')->with('leaveType:id,name')->get()->groupBy(fn (LeaveApplication $application): string => $application->leaveType?->name ?? 'Leave')
                ->map(fn ($group, $name): array => ['name' => $name, 'days' => round((float) $group->sum('days'), 2)])->sortByDesc('days')->values()->all(),
            'requests' => $base()->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status')->map(fn ($total): int => (int) $total)->all(),
        ];
    }

    /**
     * Audit trail of HR actions, shown only to users whose scope covers every company.
     *
     * @return list<array{action: string, actor: string|null, at: string}>
     */
    private function activities(User $user): array
    {
        if (! $this->scope->isUnrestricted($user) || ! $user->hasPermissionTo('hrms.reports.view')) {
            return [];
        }

        return AuditLog::query()->with('actor:id,name')->where('action', 'like', 'hrms.%')->latest('occurred_at')->latest('id')->limit(10)->get()
            ->map(fn (AuditLog $log): array => ['action' => ucfirst(str_replace(['hrms.', '.', '-', '_'], ['', ' ', ' ', ' '], $log->action)), 'actor' => $log->actor?->name, 'at' => $log->occurred_at?->toIso8601String() ?? $log->created_at?->toIso8601String()])->all();
    }
}
