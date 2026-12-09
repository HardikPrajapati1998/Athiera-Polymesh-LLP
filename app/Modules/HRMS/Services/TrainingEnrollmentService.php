<?php

namespace App\Modules\HRMS\Services;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\TrainingAttendance;
use App\Modules\HRMS\Models\TrainingCertificate;
use App\Modules\HRMS\Models\TrainingEnrollment;
use App\Modules\HRMS\Models\TrainingFeedback;
use App\Modules\HRMS\Models\TrainingProgram;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\NumberSequence;
use Dompdf\Dompdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enrollment, attendance, completion, feedback and certificates for training programs.
 */
class TrainingEnrollmentService
{
    public const RELATIONS = [
        'program:id,company_id,title,mode,location,start_date,end_date,status,issues_certificate',
        'employee:id,user_id,employee_code,first_name,middle_name,last_name,department_id,company_id',
        'employee.department:id,name', 'feedback', 'certificate',
    ];

    public function __construct(
        private AuditLogger $auditLogger,
        private EmployeeAccess $access,
        private PermissionService $permissions,
        private NumberSequence $sequence,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = TrainingEnrollment::query()->with(self::RELATIONS)
            ->withCount(['attendance as attended_days' => fn (Builder $days) => $days->where('present', true)])
            ->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        if (filter_var($params['mine'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('employee_id', $this->access->currentEmployee($user)?->getKey() ?? 0);
        }

        foreach (['program_id', 'employee_id', 'status'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        return $query->latest('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    public function show(TrainingEnrollment $enrollment): TrainingEnrollment
    {
        return $enrollment->load(self::RELATIONS)->loadCount(['attendance as attended_days' => fn (Builder $days) => $days->where('present', true)]);
    }

    /**
     * Enrolls the actor (no employee ids) or nominates the given employees.
     *
     * @param  list<int>|null  $employeeIds
     * @return Collection<int, TrainingEnrollment>
     */
    public function enroll(User $actor, TrainingProgram $program, ?array $employeeIds): Collection
    {
        $me = $this->access->currentEmployee($actor);
        $targets = $employeeIds === null ? ($me === null ? [] : [$me->getKey()]) : array_values(array_unique($employeeIds));

        if ($targets === []) {
            throw ValidationException::withMessages(['employee_ids' => 'Your login is not linked to an employee record.']);
        }

        return DB::transaction(function () use ($actor, $program, $targets, $employeeIds, $me): Collection {
            $locked = TrainingProgram::query()->lockForUpdate()->findOrFail($program->getKey());

            if ($locked->status !== 'published') {
                throw ValidationException::withMessages(['program_id' => 'Enrollment is open only for published programs.']);
            }

            if ($locked->end_date->lt(Carbon::today())) {
                throw ValidationException::withMessages(['program_id' => 'This program has already ended.']);
            }

            $employees = Employee::query()->whereIn('id', $targets)->get();

            if ($employees->count() !== count($targets)) {
                throw ValidationException::withMessages(['employee_ids' => 'One or more employees were not found.']);
            }

            foreach ($employees as $employee) {
                $this->assertEligible($actor, $employee, $locked, $employeeIds === null && $me?->getKey() === $employee->getKey());
            }

            $existing = TrainingEnrollment::query()->where('program_id', $locked->getKey())->whereIn('employee_id', $targets)->get()->keyBy('employee_id');
            $adding = $employees->filter(fn (Employee $employee): bool => ($existing[$employee->getKey()]->status ?? 'cancelled') === 'cancelled');

            if ($adding->count() < $employees->count()) {
                throw ValidationException::withMessages(['employee_ids' => 'Some employees are already enrolled in this program.']);
            }

            if ($locked->capacity !== null && $locked->enrollments()->where('status', '!=', 'cancelled')->count() + $adding->count() > $locked->capacity) {
                throw ValidationException::withMessages(['program_id' => 'This program does not have enough seats left.']);
            }

            $created = $adding->map(function (Employee $employee) use ($existing, $locked, $actor): TrainingEnrollment {
                $enrollment = $existing[$employee->getKey()] ?? new TrainingEnrollment(['program_id' => $locked->getKey(), 'employee_id' => $employee->getKey()]);
                $enrollment->fill(['status' => 'enrolled', 'nominated_by' => $actor->getKey(), 'score' => null, 'remarks' => null, 'completed_at' => null])->save();
                $this->auditLogger->record($actor, 'hrms.training-enrollment.created', $enrollment, [], ['program_id' => $locked->getKey(), 'employee_id' => $employee->getKey()]);

                return $this->show($enrollment);
            });

            return $created->values();
        });
    }

    private function assertEligible(User $actor, Employee $employee, TrainingProgram $program, bool $self): void
    {
        if ($employee->status !== 'active' || $employee->company_id !== $program->company_id) {
            throw ValidationException::withMessages(['employee_ids' => "{$employee->full_name} cannot join this program (inactive or another company)."]);
        }

        if ($self) {
            if (! $actor->hasPermissionTo('hrms.training.create')) {
                throw new AuthorizationException('You cannot enroll yourself.');
            }

            return;
        }

        if (! $actor->hasPermissionTo('hrms.training.update') || ! $this->access->canSee($actor, $employee)) {
            throw new AuthorizationException('You can nominate only employees you manage.');
        }
    }

    public function cancel(TrainingEnrollment $enrollment, User $actor): TrainingEnrollment
    {
        return DB::transaction(function () use ($enrollment, $actor): TrainingEnrollment {
            $locked = TrainingEnrollment::query()->lockForUpdate()->with('program')->findOrFail($enrollment->getKey());

            if ($locked->status !== 'enrolled') {
                throw ValidationException::withMessages(['status' => 'Only an active enrollment can be cancelled.']);
            }

            if ($locked->program->start_date->lte(Carbon::today())) {
                throw ValidationException::withMessages(['status' => 'The program has already started; ask HR to record the outcome instead.']);
            }

            $locked->update(['status' => 'cancelled']);
            $this->auditLogger->record($actor, 'hrms.training-enrollment.cancelled', $locked, ['status' => 'enrolled'], ['status' => 'cancelled']);

            return $this->show($locked);
        });
    }

    /**
     * Attendance sheet of one session day: every active enrollment with its mark (null when unmarked).
     *
     * @return list<array<string, mixed>>
     */
    public function sheet(TrainingProgram $program, Carbon $date): array
    {
        $marks = TrainingAttendance::query()->whereDate('session_date', $date->toDateString())
            ->whereIn('enrollment_id', $program->enrollments()->select('id'))->pluck('present', 'enrollment_id');

        return $program->enrollments()->with(['employee:id,employee_code,first_name,middle_name,last_name'])->where('status', '!=', 'cancelled')->get()
            ->sortBy(fn (TrainingEnrollment $enrollment) => $enrollment->employee->first_name)->values()
            ->map(fn (TrainingEnrollment $enrollment): array => [
                'enrollment_id' => $enrollment->getKey(), 'status' => $enrollment->status,
                'employee' => ['id' => $enrollment->employee->getKey(), 'employee_code' => $enrollment->employee->employee_code, 'full_name' => $enrollment->employee->full_name],
                'present' => $marks->has($enrollment->getKey()) ? (bool) $marks[$enrollment->getKey()] : null,
            ])->all();
    }

    /**
     * @param  list<array{enrollment_id: int, present: bool}>  $records
     */
    public function markAttendance(User $actor, TrainingProgram $program, Carbon $date, array $records): void
    {
        if ($program->status !== 'published') {
            throw ValidationException::withMessages(['date' => 'Attendance can be marked only for a published program.']);
        }

        if ($date->lt($program->start_date) || $date->gt($program->end_date) || $date->isFuture()) {
            throw ValidationException::withMessages(['date' => 'Choose a session day between the start and end of the program, not in the future.']);
        }

        DB::transaction(function () use ($actor, $program, $date, $records): void {
            $valid = $program->enrollments()->where('status', 'enrolled')->pluck('id')->all();

            foreach ($records as $record) {
                if (! in_array($record['enrollment_id'], $valid, true)) {
                    throw ValidationException::withMessages(['records' => 'An attendance row does not belong to an active enrollment of this program.']);
                }

                TrainingAttendance::query()->updateOrCreate(
                    ['enrollment_id' => $record['enrollment_id'], 'session_date' => $date->toDateString()],
                    ['present' => (bool) $record['present'], 'marked_by' => $actor->getKey()],
                );
            }

            $this->auditLogger->record($actor, 'hrms.training-attendance.marked', $program, [], ['date' => $date->toDateString(), 'rows' => count($records)]);
        });
    }

    /**
     * Records the outcome of an enrollment; a passing outcome needs attendance and issues the certificate.
     *
     * @param  array{outcome: string, score?: float|null, remarks?: string|null}  $data
     */
    public function complete(User $actor, TrainingEnrollment $enrollment, array $data): TrainingEnrollment
    {
        return DB::transaction(function () use ($actor, $enrollment, $data): TrainingEnrollment {
            $locked = TrainingEnrollment::query()->lockForUpdate()->with(['program', 'employee'])->findOrFail($enrollment->getKey());

            if ($this->access->isSelf($actor, $locked->employee) && ! $this->permissions->isSuperAdministrator($actor)) {
                throw new AuthorizationException('You cannot record the outcome of your own training.');
            }

            if ($locked->status !== 'enrolled') {
                throw ValidationException::withMessages(['status' => 'The outcome was already recorded or the enrollment was cancelled.']);
            }

            if ($locked->program->status !== 'published' || $locked->program->start_date->isFuture()) {
                throw ValidationException::withMessages(['status' => 'An outcome can be recorded only after a published program has started.']);
            }

            $passed = $data['outcome'] === 'completed';

            if ($passed && ! $locked->attendance()->where('present', true)->exists()) {
                throw ValidationException::withMessages(['outcome' => 'Mark attendance for at least one session before completing.']);
            }

            $locked->update(['status' => $passed ? 'completed' : 'failed', 'score' => $data['score'] ?? null, 'remarks' => $data['remarks'] ?? null, 'completed_at' => now()]);

            if ($passed && $locked->program->issues_certificate) {
                TrainingCertificate::query()->create(['enrollment_id' => $locked->getKey(), 'number' => $this->sequence->next('training-certificate', 'TC-', 6), 'issued_on' => Carbon::today(), 'issued_by' => $actor->getKey()]);
            }

            $this->auditLogger->record($actor, 'hrms.training-enrollment.'.($passed ? 'completed' : 'failed'), $locked, ['status' => 'enrolled'], ['status' => $locked->status, 'score' => $locked->score]);

            return $this->show($locked);
        });
    }

    /**
     * @param  array{rating: int, comments?: string|null}  $data
     */
    public function giveFeedback(User $actor, TrainingEnrollment $enrollment, array $data): TrainingEnrollment
    {
        if (! $this->access->isSelf($actor, $enrollment->employee)) {
            throw new AuthorizationException('Only the participant can give feedback.');
        }

        if (! in_array($enrollment->status, ['completed', 'failed'], true)) {
            throw ValidationException::withMessages(['status' => 'Feedback can be given after the training is finished.']);
        }

        if ($enrollment->feedback()->exists()) {
            throw ValidationException::withMessages(['rating' => 'You have already given feedback for this training.']);
        }

        TrainingFeedback::query()->create(['enrollment_id' => $enrollment->getKey(), 'rating' => $data['rating'], 'comments' => $data['comments'] ?? null]);
        $this->auditLogger->record($actor, 'hrms.training-feedback.created', $enrollment, [], ['rating' => $data['rating']]);

        return $this->show($enrollment->refresh());
    }

    /**
     * Feedback summary of a program, for HR.
     *
     * @return array{count: int, average: float|null, comments: list<array{rating: int, comments: string|null}>}
     */
    public function feedbackSummary(TrainingProgram $program): array
    {
        $rows = TrainingFeedback::query()->whereIn('enrollment_id', $program->enrollments()->select('id'))->latest('id')->get();

        return ['count' => $rows->count(), 'average' => $rows->isEmpty() ? null : round((float) $rows->avg('rating'), 2), 'comments' => $rows->map(fn (TrainingFeedback $row): array => ['rating' => $row->rating, 'comments' => $row->comments])->all()];
    }

    public function certificatePdf(TrainingEnrollment $enrollment, User $actor): string
    {
        $enrollment->load(['program.company', 'program.trainer', 'employee', 'certificate']);

        if ($enrollment->certificate === null) {
            throw ValidationException::withMessages(['certificate' => 'No certificate has been issued for this enrollment.']);
        }

        $dompdf = new Dompdf(['isRemoteEnabled' => false, 'isPhpEnabled' => false]);
        $dompdf->loadHtml(view('hrms.training-certificate', ['enrollment' => $enrollment, 'certificate' => $enrollment->certificate, 'program' => $enrollment->program, 'employee' => $enrollment->employee, 'company' => $enrollment->program->company])->render());
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        $this->auditLogger->record($actor, 'hrms.training-certificate.downloaded', $enrollment->employee, [], ['number' => $enrollment->certificate->number]);

        return $dompdf->output();
    }
}
