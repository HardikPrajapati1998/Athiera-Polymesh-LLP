<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Attendance;
use App\Modules\HRMS\Models\AttendanceCorrection;
use App\Modules\HRMS\Support\EmployeeAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceCorrectionService
{
    public function __construct(private AuditLogger $auditLogger, private EmployeeAccess $access, private AttendanceService $attendance) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = AttendanceCorrection::query()
            ->with('employee:id,employee_code,first_name,middle_name,last_name')
            ->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        foreach (['status', 'employee_id'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        return $query->latest('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function request(User $user, array $data): AttendanceCorrection
    {
        $employee = $this->access->currentEmployee($user);

        if ($employee === null) {
            throw ValidationException::withMessages(['attendance_date' => 'Your account is not linked to an employee record.']);
        }

        return DB::transaction(function () use ($employee, $data, $user): AttendanceCorrection {
            $date = Carbon::parse($data['attendance_date'])->startOfDay();
            $in = Carbon::parse($data['requested_check_in']);
            $out = filled($data['requested_check_out'] ?? null) ? Carbon::parse($data['requested_check_out']) : null;

            if ($date->lt(now()->subDays(app(SettingsService::class)->int('attendance.correction_window_days'))->startOfDay())) {
                throw ValidationException::withMessages(['attendance_date' => 'Corrections can only be requested for the last '.app(SettingsService::class)->int('attendance.correction_window_days').' days.']);
            }

            $this->attendance->assertTimes($employee, $date, $in, $out);

            if (AttendanceCorrection::query()->where('employee_id', $employee->getKey())->whereDate('attendance_date', $date->toDateString())->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['attendance_date' => 'A correction is already pending for this date.']);
            }

            $correction = AttendanceCorrection::query()->create([
                'employee_id' => $employee->getKey(),
                'attendance_id' => Attendance::query()->where('employee_id', $employee->getKey())->whereDate('attendance_date', $date->toDateString())->value('id'),
                'attendance_date' => $date->toDateString(), 'requested_check_in' => $in, 'requested_check_out' => $out, 'reason' => $data['reason'], 'status' => 'pending',
            ]);
            $this->auditLogger->record($user, 'hrms.attendance-correction.requested', $employee, [], ['date' => $date->toDateString()]);

            app(HrmsNotifier::class)->send(app(HrmsNotifier::class)->approvers($employee, 'hrms.attendance-corrections.approve'), 'attendance-correction.requested', ['employee' => $employee->full_name, 'date' => $date->toDateString()], ['correction_id' => $correction->getKey()], $user);

            return $correction->load('employee:id,employee_code,first_name,middle_name,last_name');
        });
    }

    public function decide(AttendanceCorrection $correction, string $action, User $actor, ?string $note = null): AttendanceCorrection
    {
        return DB::transaction(function () use ($correction, $action, $actor, $note): AttendanceCorrection {
            $locked = AttendanceCorrection::query()->lockForUpdate()->findOrFail($correction->getKey());

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'This correction has already been decided.']);
            }

            if (! $this->attendance->canApprove($actor, $locked->employee)) {
                throw ValidationException::withMessages(['status' => 'You cannot decide your own correction request.']);
            }

            if ($action === 'reject' && blank($note)) {
                throw ValidationException::withMessages(['note' => 'A reason is required to reject a correction.']);
            }

            if ($action === 'approve') {
                $record = $this->attendance->applyCorrection($locked->employee, $locked->attendance_date, $locked->requested_check_in, $locked->requested_check_out, $actor, 'Correction: '.$locked->reason);
                $locked->attendance_id = $record->getKey();
            }

            $locked->update(['status' => $action === 'approve' ? 'approved' : 'rejected', 'decided_by' => $actor->getKey(), 'decided_at' => now(), 'decision_note' => $note]);
            $this->auditLogger->record($actor, "hrms.attendance-correction.{$action}", $locked->employee, ['status' => 'pending'], ['status' => $locked->status], ['note' => $note]);

            app(HrmsNotifier::class)->send(app(HrmsNotifier::class)->employee($locked->employee), 'attendance-correction.decided', ['date' => $locked->attendance_date->toDateString(), 'status' => $locked->status], ['correction_id' => $locked->getKey()], $actor);

            return $locked->load('employee:id,employee_code,first_name,middle_name,last_name');
        });
    }
}
