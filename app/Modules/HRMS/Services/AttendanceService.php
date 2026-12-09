<?php

namespace App\Modules\HRMS\Services;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Attendance;
use App\Modules\HRMS\Models\AttendanceLog;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Shift;
use App\Modules\HRMS\Support\AttendanceCalculator;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\Masker;
use App\Modules\HRMS\Support\ShiftResolver;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceService
{
    public function __construct(
        private AuditLogger $auditLogger,
        private EmployeeAccess $access,
        private AttendanceCalculator $calculator,
        private PermissionService $permissions,
        private ShiftResolver $resolver,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        return $this->filtered($user, $params)->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function export(User $user, array $params): StreamedResponse
    {
        $query = $this->filtered($user, $params);
        $this->auditLogger->record($user, 'hrms.attendance.exported', null, [], ['filters' => array_filter($params)]);

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Employee ID', 'Employee', 'Department', 'Shift', 'Check in', 'Check out', 'Status', 'Approval']);
            $query->chunk(200, function ($records) use ($out): void {
                foreach ($records as $record) {
                    fputcsv($out, array_map([Masker::class, 'safeCell'], [$record->attendance_date->toDateString(), $record->employee->employee_code, $record->employee->full_name, $record->employee->department?->name, $record->shift?->name, $record->check_in_at, $record->check_out_at, $record->status, $record->approval_status]));
                }
            });
            fclose($out);
        }, 'attendance.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return Builder<Attendance>
     */
    private function filtered(User $user, array $params): Builder
    {
        $query = Attendance::query()
            ->with(['employee:id,employee_code,first_name,middle_name,last_name,department_id', 'employee.department:id,name', 'shift:id,name,code'])
            ->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        foreach (['employee_id', 'status', 'approval_status'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        if (filled($params['department_id'] ?? null)) {
            $query->whereHas('employee', fn (Builder $employee) => $employee->where('department_id', $params['department_id']));
        }

        if (filled($params['from'] ?? null)) {
            $query->whereDate('attendance_date', '>=', $params['from']);
        }

        if (filled($params['to'] ?? null)) {
            $query->whereDate('attendance_date', '<=', $params['to']);
        }

        return $query->orderByDesc('attendance_date')->orderByDesc('id');
    }

    /**
     * @return array{employee: Employee|null, record: Attendance|null, shift: Shift|null}
     */
    public function today(User $user): array
    {
        $employee = $this->access->currentEmployee($user);

        if ($employee === null) {
            return ['employee' => null, 'record' => null, 'shift' => null];
        }

        $record = Attendance::query()->where('employee_id', $employee->getKey())
            ->where(fn (Builder $query) => $query->whereDate('attendance_date', now()->toDateString())->orWhereNull('check_out_at'))
            ->where('check_in_at', '>=', now()->subDay())->latest('check_in_at')->first();

        return ['employee' => $employee, 'record' => $record, 'shift' => $this->shiftFor($employee)];
    }

    public function checkIn(User $user, ?string $ip = null): Attendance
    {
        $employee = $this->selfEmployee($user);

        return DB::transaction(function () use ($employee, $user, $ip): Attendance {
            $now = now();
            $this->assertEmployable($employee, $now);
            $open = Attendance::query()->where('employee_id', $employee->getKey())->whereNull('check_out_at')->where('check_in_at', '>=', $now->copy()->subDay())->lockForUpdate()->first();

            if ($open !== null) {
                throw ValidationException::withMessages(['attendance' => $open->attendance_date->isToday() ? 'You have already checked in today.' : "You have an open attendance from {$open->attendance_date->toDateString()}. Check out first."]);
            }

            if (Attendance::query()->where('employee_id', $employee->getKey())->whereDate('attendance_date', $now->toDateString())->exists()) {
                throw ValidationException::withMessages(['attendance' => 'Your attendance for today is already recorded.']);
            }

            return $this->write($employee, $now->copy()->startOfDay(), $now, null, ['source' => 'self', 'approval_status' => 'approved'], $user, 'check_in', null, $ip);
        });
    }

    public function checkOut(User $user): Attendance
    {
        $employee = $this->selfEmployee($user);

        return DB::transaction(function () use ($employee, $user): Attendance {
            $now = now();
            $open = Attendance::query()->where('employee_id', $employee->getKey())->whereNull('check_out_at')->where('check_in_at', '>=', $now->copy()->subDay())->lockForUpdate()->latest('check_in_at')->first();

            if ($open === null) {
                throw ValidationException::withMessages(['attendance' => 'There is no open check-in to check out of.']);
            }

            return $this->write($employee, $open->attendance_date, $open->check_in_at, $now, [], $user, 'check_out', null, null, $open);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function manualEntry(array $data, User $actor): Attendance
    {
        $employee = Employee::query()->findOrFail($data['employee_id']);

        if (! $this->access->canSee($actor, $employee)) {
            throw new AuthorizationException('You cannot record attendance for this employee.');
        }

        return DB::transaction(function () use ($employee, $data, $actor): Attendance {
            $date = Carbon::parse($data['attendance_date'])->startOfDay();
            $in = Carbon::parse($data['check_in_at']);
            $out = filled($data['check_out_at'] ?? null) ? Carbon::parse($data['check_out_at']) : null;
            $this->assertTimes($employee, $date, $in, $out);

            if (Attendance::query()->where('employee_id', $employee->getKey())->whereDate('attendance_date', $date->toDateString())->exists()) {
                throw ValidationException::withMessages(['attendance_date' => 'Attendance already exists for this date. Edit the existing record instead.']);
            }

            return $this->write($employee, $date, $in, $out, ['source' => 'manual', 'approval_status' => $this->canApprove($actor, $employee) ? 'approved' : 'pending', 'remarks' => $data['remarks'] ?? null], $actor, 'manual_entry');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Attendance $attendance, array $data, User $actor): Attendance
    {
        return DB::transaction(function () use ($attendance, $data, $actor): Attendance {
            $employee = $attendance->employee;
            $in = Carbon::parse($data['check_in_at'] ?? $attendance->check_in_at);
            $out = array_key_exists('check_out_at', $data) ? (filled($data['check_out_at']) ? Carbon::parse($data['check_out_at']) : null) : $attendance->check_out_at;
            $this->assertTimes($employee, $attendance->attendance_date, $in, $out);

            return $this->write($employee, $attendance->attendance_date, $in, $out, ['remarks' => array_key_exists('remarks', $data) ? $data['remarks'] : $attendance->remarks], $actor, 'updated', $data['remarks'] ?? null, null, $attendance);
        });
    }

    public function delete(Attendance $attendance, User $actor): void
    {
        DB::transaction(function () use ($attendance, $actor): void {
            $this->log($attendance, 'deleted', $attendance->only(['check_in_at', 'check_out_at', 'status']), [], $actor);
            $attendance->delete();
            $this->auditLogger->record($actor, 'hrms.attendance.deleted', $attendance->employee, $attendance->only(['attendance_date', 'status']));
        });
    }

    public function decide(Attendance $attendance, string $action, User $actor, ?string $note = null): Attendance
    {
        return DB::transaction(function () use ($attendance, $action, $actor, $note): Attendance {
            $locked = Attendance::query()->lockForUpdate()->findOrFail($attendance->getKey());

            if ($locked->approval_status !== 'pending') {
                throw ValidationException::withMessages(['approval_status' => 'Only pending attendance can be approved or rejected.']);
            }

            if (! $this->canApprove($actor, $locked->employee)) {
                throw ValidationException::withMessages(['approval_status' => 'You cannot approve your own attendance.']);
            }

            if ($action === 'reject' && blank($note)) {
                throw ValidationException::withMessages(['note' => 'A reason is required to reject attendance.']);
            }

            $status = $action === 'approve' ? 'approved' : 'rejected';
            $locked->update(['approval_status' => $status, 'approved_by' => $actor->getKey(), 'approved_at' => now()]);
            $this->log($locked, $action === 'approve' ? 'approved' : 'rejected', ['approval_status' => 'pending'], ['approval_status' => $status], $actor, $note);
            $this->auditLogger->record($actor, "hrms.attendance.{$action}", $locked->employee, ['approval_status' => 'pending'], ['approval_status' => $status], ['date' => $locked->attendance_date->toDateString()]);

            return $locked->load('employee:id,employee_code,first_name,middle_name,last_name');
        });
    }

    /**
     * @return Collection<int, AttendanceLog>
     */
    public function logs(Attendance $attendance): Collection
    {
        return AttendanceLog::query()->where('employee_id', $attendance->employee_id)->whereDate('attendance_date', $attendance->attendance_date->toDateString())->orderByDesc('id')->get();
    }

    /**
     * Creates or updates the record for a date from an approved correction.
     */
    public function applyCorrection(Employee $employee, CarbonInterface $date, CarbonInterface $in, ?CarbonInterface $out, User $actor, ?string $note): Attendance
    {
        $this->assertTimes($employee, $date, $in, $out);
        $existing = Attendance::query()->where('employee_id', $employee->getKey())->whereDate('attendance_date', $date->toDateString())->lockForUpdate()->first();

        return $this->write($employee, $date, $in, $out, ['source' => 'correction', 'approval_status' => 'approved', 'approved_by' => $actor->getKey(), 'approved_at' => now(), 'remarks' => $note], $actor, 'corrected', $note, null, $existing);
    }

    public function shiftFor(Employee $employee, ?CarbonInterface $date = null): ?Shift
    {
        return $this->resolver->forDate($employee, $date ?? now());
    }

    public function canApprove(User $actor, Employee $employee): bool
    {
        return $actor->hasPermissionTo('hrms.attendance.approve')
            && ($this->permissions->isSuperAdministrator($actor) || ! $this->access->isSelf($actor, $employee));
    }

    public function assertTimes(Employee $employee, CarbonInterface $date, CarbonInterface $in, ?CarbonInterface $out): void
    {
        if ($date->isFuture() && ! $date->isToday()) {
            throw ValidationException::withMessages(['attendance_date' => 'Attendance cannot be recorded for a future date.']);
        }

        if ($date->lt($employee->joining_date->startOfDay())) {
            throw ValidationException::withMessages(['attendance_date' => 'Attendance cannot be recorded before the joining date.']);
        }

        if (! $in->isSameDay($date)) {
            throw ValidationException::withMessages(['check_in_at' => 'The check-in must fall on the attendance date.']);
        }

        if ($in->isFuture()) {
            throw ValidationException::withMessages(['check_in_at' => 'The check-in cannot be in the future.']);
        }

        if ($out !== null && ($out->lte($in) || $in->diffInMinutes($out, true) > 1440 || $out->isFuture())) {
            throw ValidationException::withMessages(['check_out_at' => 'The check-out must be after the check-in, within 24 hours, and not in the future.']);
        }
    }

    private function selfEmployee(User $user): Employee
    {
        $employee = $this->access->currentEmployee($user);

        if ($employee === null) {
            throw ValidationException::withMessages(['attendance' => 'Your account is not linked to an employee record.']);
        }

        return $employee;
    }

    private function assertEmployable(Employee $employee, CarbonInterface $at): void
    {
        if ($employee->status !== 'active' || $employee->joining_date->gt($at)) {
            throw ValidationException::withMessages(['attendance' => 'Attendance can only be marked for active employees who have joined.']);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function write(Employee $employee, CarbonInterface $date, CarbonInterface $in, ?CarbonInterface $out, array $attributes, User $actor, string $action, ?string $note = null, ?string $ip = null, ?Attendance $existing = null): Attendance
    {
        $shift = $this->shiftFor($employee, $date);
        $values = [...$this->calculator->calculate($shift, $date, $in, $out), 'shift_id' => $shift?->getKey(), 'check_in_at' => $in, 'check_out_at' => $out, ...$attributes];
        $old = $existing?->only(['check_in_at', 'check_out_at', 'status', 'late_minutes', 'worked_minutes']) ?? [];

        if ($existing === null) {
            $record = Attendance::query()->create(['employee_id' => $employee->getKey(), 'attendance_date' => $date->toDateString(), ...$values]);
        } else {
            $existing->update($values);
            $record = $existing->refresh();
        }

        $this->log($record, $action, $old, $record->only(['check_in_at', 'check_out_at', 'status', 'late_minutes', 'worked_minutes']), $actor, $note, $ip);
        $this->auditLogger->record($actor, "hrms.attendance.{$action}", $employee, $old, $record->only(['attendance_date', 'status', 'approval_status']));

        return $record->load(['employee:id,employee_code,first_name,middle_name,last_name,department_id', 'shift:id,name,code']);
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function log(Attendance $record, string $action, array $old, array $new, User $actor, ?string $note = null, ?string $ip = null): void
    {
        AttendanceLog::query()->create([
            'attendance_id' => $record->getKey(), 'employee_id' => $record->employee_id, 'attendance_date' => $record->attendance_date->toDateString(),
            'action' => $action, 'old_values' => $old, 'new_values' => $ip ? $new + ['ip' => $ip] : $new, 'note' => $note, 'actor_id' => $actor->getKey(),
        ]);
    }
}
