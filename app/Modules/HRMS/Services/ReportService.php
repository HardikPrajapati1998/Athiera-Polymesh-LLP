<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeDocument;
use App\Modules\HRMS\Models\Expense;
use App\Modules\HRMS\Models\LeaveTransaction;
use App\Modules\HRMS\Models\PayrollItem;
use App\Modules\HRMS\Models\Separation;
use App\Modules\HRMS\Models\TrainingEnrollment;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\Masker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * HR reports. Each report is limited to employees the user can see; sensitive ones also need the matching module permission.
 */
class ReportService
{
    private const ATTENDANCE_LIMIT = 1000;

    public function __construct(
        private EmployeeAccess $access,
        private EmployeeService $employees,
        private AttendanceSummaryService $attendance,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @return array<string, array{title: string, description: string, permission: string|null, filters: list<string>}>
     */
    public function definitions(): array
    {
        return [
            'employee-master' => ['title' => 'Employee master', 'description' => 'Every employee with organisation details.', 'permission' => null, 'filters' => ['company_id', 'branch_id', 'department_id', 'status', 'from', 'to']],
            'headcount' => ['title' => 'Headcount', 'description' => 'Employees by department, branch, designation or status.', 'permission' => null, 'filters' => ['company_id', 'group_by']],
            'attendance-summary' => ['title' => 'Attendance summary', 'description' => 'Monthly attendance totals per employee.', 'permission' => 'hrms.attendance.view', 'filters' => ['company_id', 'branch_id', 'department_id', 'month']],
            'leave-balance' => ['title' => 'Leave balances', 'description' => 'Credited, used and remaining leave per employee.', 'permission' => 'hrms.leave-balances.view', 'filters' => ['company_id', 'department_id', 'year']],
            'joiners-leavers' => ['title' => 'Joiners and leavers', 'description' => 'New joinings and completed separations with the attrition rate.', 'permission' => null, 'filters' => ['company_id', 'from', 'to']],
            'payroll-register' => ['title' => 'Payroll register', 'description' => 'Gross, deductions and net pay for a month.', 'permission' => 'hrms.payroll.view', 'filters' => ['company_id', 'period']],
            'training' => ['title' => 'Training completion', 'description' => 'Enrollments and outcomes per program.', 'permission' => 'hrms.training.view', 'filters' => ['company_id', 'status', 'from', 'to']],
            'document-expiry' => ['title' => 'Document expiry', 'description' => 'Current documents that expired or expire soon.', 'permission' => 'hrms.documents.view', 'filters' => ['company_id', 'days']],
            'expense-summary' => ['title' => 'Expense summary', 'description' => 'Claims and amounts by category.', 'permission' => 'hrms.expenses.view', 'filters' => ['company_id', 'status', 'from', 'to']],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function catalog(User $user): array
    {
        return collect($this->definitions())->filter(fn (array $definition): bool => $this->allowed($user, $definition))->all();
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{key: string, title: string, columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function run(User $user, string $key, array $params): array
    {
        $definition = $this->definitions()[$key] ?? null;

        abort_if($definition === null, 404);
        abort_unless($this->allowed($user, $definition), 403);

        [$columns, $rows, $summary] = match ($key) {
            'employee-master' => $this->employeeMaster($user, $params),
            'headcount' => $this->headcount($user, $params),
            'attendance-summary' => $this->attendanceSummary($user, $params),
            'leave-balance' => $this->leaveBalance($user, $params),
            'joiners-leavers' => $this->joinersLeavers($user, $params),
            'payroll-register' => $this->payrollRegister($user, $params),
            'training' => $this->training($user, $params),
            'document-expiry' => $this->documentExpiry($user, $params),
            'expense-summary' => $this->expenseSummary($user, $params),
        };

        return ['key' => $key, 'title' => $definition['title'], 'columns' => array_map(fn (string $column, string $label): array => ['key' => $column, 'label' => $label], array_keys($columns), $columns), 'rows' => $rows, 'summary' => $summary];
    }

    /**
     * Streams the whole report (not just one page) as CSV or XLSX.
     *
     * @param  array<string, mixed>  $params
     */
    public function export(User $user, string $key, array $params, string $format): StreamedResponse
    {
        $report = $this->run($user, $key, $params);
        $this->auditLogger->record($user, 'hrms.report.exported', null, [], ['report' => $key, 'format' => $format, 'rows' => count($report['rows'])]);
        $isCsv = $format === 'csv';

        return new StreamedResponse(function () use ($report, $isCsv): void {
            $writer = $isCsv ? new CsvWriter : new XlsxWriter;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues(array_column($report['columns'], 'label')));

            foreach ($report['rows'] as $row) {
                $writer->addRow(Row::fromValues(array_map(fn (array $column) => Masker::safeCell($row[$column['key']] ?? null), $report['columns'])));
            }

            $writer->close();
        }, 200, [
            'Content-Type' => $isCsv ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$key.'-'.now()->format('Ymd-His').($isCsv ? '.csv' : '.xlsx').'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param  array{permission: string|null}  $definition
     */
    private function allowed(User $user, array $definition): bool
    {
        return $user->hasPermissionTo('hrms.reports.view') && ($definition['permission'] === null || $user->hasPermissionTo($definition['permission']));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return Builder<Employee>
     */
    private function scoped(User $user, array $params): Builder
    {
        $query = $this->access->constrain(Employee::query(), $user);

        foreach (['company_id', 'branch_id', 'department_id'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: Carbon, 1: Carbon}
     */
    private function range(array $params, ?Carbon $defaultFrom = null): array
    {
        $to = filled($params['to'] ?? null) ? Carbon::parse($params['to']) : today();
        $from = filled($params['from'] ?? null) ? Carbon::parse($params['from']) : ($defaultFrom ?? $to->copy()->startOfYear());

        if ($from->gt($to)) {
            throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }

        return [$from->startOfDay(), $to->endOfDay()];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: array<string, string>, 1: list<array<string, mixed>>, 2: array<string, mixed>}
     */
    private function employeeMaster(User $user, array $params): array
    {
        $query = $this->employees->filteredQuery($user, $params);

        if (filled($params['from'] ?? null)) {
            $query->whereDate('joining_date', '>=', $params['from']);
        }

        if (filled($params['to'] ?? null)) {
            $query->whereDate('joining_date', '<=', $params['to']);
        }

        $rows = $query->get()->map(fn (Employee $employee): array => [
            'employee_code' => $employee->employee_code, 'name' => $employee->full_name, 'company' => $employee->company?->name, 'branch' => $employee->branch?->name,
            'department' => $employee->department?->name, 'designation' => $employee->designation?->name, 'employment_type' => str_replace('_', ' ', $employee->employment_type),
            'joining_date' => $employee->joining_date?->toDateString(), 'manager' => $employee->reportingManager?->full_name, 'status' => str_replace('_', ' ', $employee->status),
        ])->all();

        return [
            ['employee_code' => 'Employee ID', 'name' => 'Name', 'company' => 'Company', 'branch' => 'Branch', 'department' => 'Department', 'designation' => 'Designation', 'employment_type' => 'Type', 'joining_date' => 'Joined', 'manager' => 'Reporting manager', 'status' => 'Status'],
            $rows, ['employees' => count($rows)],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: array<string, string>, 1: list<array<string, mixed>>, 2: array<string, mixed>}
     */
    private function headcount(User $user, array $params): array
    {
        $group = in_array($params['group_by'] ?? 'department', ['department', 'branch', 'designation', 'company'], true) ? ($params['group_by'] ?? 'department') : 'department';
        $relation = $group;
        $rows = $this->scoped($user, $params)->with("{$relation}:id,name")->get()->groupBy(fn (Employee $employee): string => $employee->{$relation}?->name ?? 'Unassigned')
            ->map(fn (Collection $people, string $name): array => [
                'group' => $name, 'active' => $people->where('status', 'active')->count(), 'on_notice' => $people->where('status', 'on_notice')->count(),
                'inactive' => $people->where('status', 'inactive')->count(), 'separated' => $people->where('status', 'separated')->count(), 'total' => $people->count(),
            ])->sortByDesc('total')->values()->all();

        return [
            ['group' => ucfirst($group), 'active' => 'Active', 'on_notice' => 'On notice', 'inactive' => 'Inactive', 'separated' => 'Separated', 'total' => 'Total'],
            $rows, ['total' => array_sum(array_column($rows, 'total')), 'active' => array_sum(array_column($rows, 'active'))],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: array<string, string>, 1: list<array<string, mixed>>, 2: array<string, mixed>}
     */
    private function attendanceSummary(User $user, array $params): array
    {
        $month = Carbon::createFromFormat('Y-m', $params['month'] ?? today()->format('Y-m'))->startOfMonth();
        $people = $this->scoped($user, $params)->whereIn('status', ['active', 'on_notice'])->whereDate('joining_date', '<=', $month->copy()->endOfMonth())->with('department:id,name')->orderBy('first_name')->limit(self::ATTENDANCE_LIMIT + 1)->get();

        if ($people->count() > self::ATTENDANCE_LIMIT) {
            throw ValidationException::withMessages(['company_id' => 'Too many employees for one report; filter by company, branch or department.']);
        }

        $rows = $people->map(function (Employee $employee) use ($month): array {
            $totals = $this->attendance->monthTotals($employee, $month);

            return ['employee_code' => $employee->employee_code, 'name' => $employee->full_name, 'department' => $employee->department?->name, 'present' => $totals['present'], 'half_day' => $totals['half_day'], 'absent' => $totals['absent'], 'leave' => $totals['leave'], 'weekly_off' => $totals['weekly_off'], 'holiday' => $totals['holiday'], 'late' => $totals['late_count'], 'overtime_hours' => round($totals['overtime_minutes'] / 60, 2), 'payable_days' => $totals['payable_days']];
        })->all();

        return [
            ['employee_code' => 'Employee ID', 'name' => 'Name', 'department' => 'Department', 'present' => 'Present', 'half_day' => 'Half day', 'absent' => 'Absent', 'leave' => 'Leave', 'weekly_off' => 'Weekly off', 'holiday' => 'Holiday', 'late' => 'Late', 'overtime_hours' => 'Overtime (h)', 'payable_days' => 'Payable days'],
            $rows, ['month' => $month->format('Y-m'), 'employees' => count($rows), 'absent_days' => array_sum(array_column($rows, 'absent'))],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: array<string, string>, 1: list<array<string, mixed>>, 2: array<string, mixed>}
     */
    private function leaveBalance(User $user, array $params): array
    {
        $year = (int) ($params['year'] ?? today()->year);
        $people = $this->scoped($user, $params)->with('department:id,name')->get()->keyBy('id');
        $rows = LeaveTransaction::query()->with('leaveType:id,name')->where('year', $year)->whereIn('employee_id', $people->keys())->get()->groupBy(fn (LeaveTransaction $row): string => $row->employee_id.'-'.$row->leave_type_id)
            ->map(function (Collection $ledger) use ($people): array {
                $employee = $people[$ledger->first()->employee_id];

                return [
                    'employee_code' => $employee->employee_code, 'name' => $employee->full_name, 'department' => $employee->department?->name, 'leave_type' => $ledger->first()->leaveType?->name,
                    'credited' => round((float) $ledger->where('days', '>', 0)->where('type', '!=', 'reversal')->sum('days'), 2), 'used' => round(-(float) $ledger->whereIn('type', ['deduction', 'reversal'])->sum('days'), 2), 'balance' => round((float) $ledger->sum('days'), 2),
                ];
            })->sortBy([['name', 'asc'], ['leave_type', 'asc']])->values()->all();

        return [
            ['employee_code' => 'Employee ID', 'name' => 'Name', 'department' => 'Department', 'leave_type' => 'Leave type', 'credited' => 'Credited', 'used' => 'Used', 'balance' => 'Balance'],
            $rows, ['year' => $year, 'rows' => count($rows)],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: array<string, string>, 1: list<array<string, mixed>>, 2: array<string, mixed>}
     */
    private function joinersLeavers(User $user, array $params): array
    {
        [$from, $to] = $this->range($params);
        $joiners = $this->scoped($user, $params)->with('department:id,name')->whereDate('joining_date', '>=', $from->toDateString())->whereDate('joining_date', '<=', $to->toDateString())->get()
            ->map(fn (Employee $employee): array => ['event' => 'Joined', 'date' => $employee->joining_date->toDateString(), 'employee_code' => $employee->employee_code, 'name' => $employee->full_name, 'department' => $employee->department?->name, 'detail' => str_replace('_', ' ', $employee->employment_type)]);
        $leavers = Separation::query()->with('employee.department:id,name')->where('status', 'completed')->whereDate('approved_last_day', '>=', $from->toDateString())->whereDate('approved_last_day', '<=', $to->toDateString())
            ->whereIn('employee_id', $this->scoped($user, $params)->select('hrms_employees.id'))->get()
            ->map(fn (Separation $separation): array => ['event' => 'Left', 'date' => $separation->approved_last_day->toDateString(), 'employee_code' => $separation->employee->employee_code, 'name' => $separation->employee->full_name, 'department' => $separation->employee->department?->name, 'detail' => str_replace('_', ' ', $separation->type)]);
        $rows = $joiners->concat($leavers)->sortBy('date')->values()->all();
        $average = max(($this->scoped($user, $params)->whereDate('joining_date', '<=', $from->toDateString())->count() + $this->scoped($user, $params)->whereDate('joining_date', '<=', $to->toDateString())->count()) / 2, 1);

        return [
            ['event' => 'Event', 'date' => 'Date', 'employee_code' => 'Employee ID', 'name' => 'Name', 'department' => 'Department', 'detail' => 'Detail'],
            $rows, ['joiners' => $joiners->count(), 'leavers' => $leavers->count(), 'attrition_rate_percent' => round($leavers->count() / $average * 100, 2)],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: array<string, string>, 1: list<array<string, mixed>>, 2: array<string, mixed>}
     */
    private function payrollRegister(User $user, array $params): array
    {
        $period = Carbon::createFromFormat('Y-m', $params['period'] ?? today()->subMonth()->format('Y-m'))->startOfMonth();
        $items = PayrollItem::query()->with('employee:id,employee_code,first_name,middle_name,last_name,department_id', 'employee.department:id,name')->whereDate('period', $period->toDateString())
            ->whereIn('employee_id', $this->scoped($user, $params)->select('hrms_employees.id'))->get();
        $rows = $items->map(fn (PayrollItem $item): array => ['employee_code' => $item->employee->employee_code, 'name' => $item->employee->full_name, 'department' => $item->employee->department?->name, 'payable_days' => (float) $item->payable_days, 'lop_days' => (float) $item->lop_days, 'gross' => (float) $item->gross, 'deductions' => (float) $item->total_deductions, 'net' => (float) $item->net, 'employer_cost' => (float) $item->employer_contribution])->sortBy('name')->values()->all();

        return [
            ['employee_code' => 'Employee ID', 'name' => 'Name', 'department' => 'Department', 'payable_days' => 'Payable days', 'lop_days' => 'LOP days', 'gross' => 'Gross', 'deductions' => 'Deductions', 'net' => 'Net pay', 'employer_cost' => 'Employer contribution'],
            $rows, ['period' => $period->format('Y-m'), 'employees' => count($rows), 'gross' => round(array_sum(array_column($rows, 'gross')), 2), 'net' => round(array_sum(array_column($rows, 'net')), 2)],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: array<string, string>, 1: list<array<string, mixed>>, 2: array<string, mixed>}
     */
    private function training(User $user, array $params): array
    {
        [$from, $to] = $this->range($params, today()->startOfYear());
        $query = TrainingEnrollment::query()->with(['program.category:id,name', 'employee:id,employee_code,first_name,middle_name,last_name', 'certificate'])
            ->whereHas('program', fn (Builder $program) => $program->whereDate('end_date', '>=', $from->toDateString())->whereDate('start_date', '<=', $to->toDateString()))
            ->whereIn('employee_id', $this->scoped($user, $params)->select('hrms_employees.id'));

        if (filled($params['status'] ?? null)) {
            $query->where('status', $params['status']);
        }

        $items = $query->get();
        $rows = $items->map(fn (TrainingEnrollment $row): array => ['program' => $row->program->title, 'category' => $row->program->category?->name, 'employee_code' => $row->employee->employee_code, 'name' => $row->employee->full_name, 'status' => $row->status, 'score' => $row->score, 'certificate' => $row->certificate?->number])->sortBy('program')->values()->all();
        $finished = $items->whereIn('status', ['completed', 'failed'])->count();

        return [
            ['program' => 'Program', 'category' => 'Category', 'employee_code' => 'Employee ID', 'name' => 'Name', 'status' => 'Status', 'score' => 'Score', 'certificate' => 'Certificate'],
            $rows, ['enrollments' => count($rows), 'completed' => $items->where('status', 'completed')->count(), 'completion_rate_percent' => $finished === 0 ? null : round($items->where('status', 'completed')->count() / $finished * 100, 2)],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: array<string, string>, 1: list<array<string, mixed>>, 2: array<string, mixed>}
     */
    private function documentExpiry(User $user, array $params): array
    {
        $days = min(max((int) ($params['days'] ?? 60), 1), 730);
        $rows = EmployeeDocument::query()->with('employee:id,employee_code,first_name,middle_name,last_name')->where('is_current', true)->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', today()->addDays($days))
            ->whereIn('employee_id', $this->scoped($user, $params)->select('hrms_employees.id'))->orderBy('expiry_date')->get()
            ->map(fn (EmployeeDocument $document): array => ['employee_code' => $document->employee->employee_code, 'name' => $document->employee->full_name, 'category' => str_replace(['-', '_'], ' ', $document->category), 'title' => $document->title, 'expiry_date' => $document->expiry_date->toDateString(), 'days_left' => (int) today()->diffInDays($document->expiry_date, false), 'status' => $document->status])->all();

        return [
            ['employee_code' => 'Employee ID', 'name' => 'Name', 'category' => 'Category', 'title' => 'Title', 'expiry_date' => 'Expiry', 'days_left' => 'Days left', 'status' => 'Verification'],
            $rows, ['documents' => count($rows), 'expired' => count(array_filter($rows, fn (array $row): bool => $row['days_left'] < 0))],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: array<string, string>, 1: list<array<string, mixed>>, 2: array<string, mixed>}
     */
    private function expenseSummary(User $user, array $params): array
    {
        [$from, $to] = $this->range($params, today()->startOfMonth());
        $query = Expense::query()->with('category:id,name')->whereDate('expense_date', '>=', $from->toDateString())->whereDate('expense_date', '<=', $to->toDateString())
            ->whereIn('employee_id', $this->scoped($user, $params)->select('hrms_employees.id'));

        if (filled($params['status'] ?? null)) {
            $query->where('status', $params['status']);
        }

        $claims = $query->get();
        $rows = $claims->groupBy(fn (Expense $expense): string => $expense->category?->name ?? 'Uncategorised')->map(fn (Collection $group, string $name): array => [
            'category' => $name, 'claims' => $group->count(), 'amount' => round((float) $group->sum('amount'), 2),
            'approved' => round((float) $group->whereIn('status', ['approved', 'paid'])->sum('amount'), 2), 'paid' => round((float) $group->where('status', 'paid')->sum('amount'), 2),
        ])->sortByDesc('amount')->values()->all();

        return [
            ['category' => 'Category', 'claims' => 'Claims', 'amount' => 'Claimed', 'approved' => 'Approved', 'paid' => 'Paid'],
            $rows, ['claims' => $claims->count(), 'claimed' => round((float) $claims->sum('amount'), 2), 'paid' => round((float) $claims->where('status', 'paid')->sum('amount'), 2)],
        ];
    }
}
