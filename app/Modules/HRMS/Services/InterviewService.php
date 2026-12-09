<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Enums\CandidateStatus;
use App\Modules\HRMS\Enums\InterviewStatus;
use App\Modules\HRMS\Models\Candidate;
use App\Modules\HRMS\Models\CandidateInterview;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InterviewService
{
    private const SCHEDULABLE = ['shortlisted', 'interview_scheduled', 'interviewed'];

    public function __construct(private AuditLogger $auditLogger, private HrmsAccessScope $scope, private EmployeeAccess $access, private CandidateService $candidates) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $own = $this->access->currentEmployee($user)?->getKey();
        $query = CandidateInterview::query()
            ->with(['candidate:id,candidate_code,first_name,last_name,requisition_id,status', 'interviewer:id,employee_code,first_name,last_name'])
            ->where(function (Builder $nested) use ($user, $own): void {
                $nested->whereHas('candidate', fn (Builder $candidate) => $this->scope->constrain($candidate, $user, 'company_id'));

                if ($own !== null) {
                    $nested->orWhere('interviewer_id', $own);
                }
            });

        foreach (['status', 'candidate_id', 'interviewer_id'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        if (filter_var($params['mine'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('interviewer_id', $own ?? 0);
        }

        return $query->orderByDesc('scheduled_at')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function schedule(Candidate $candidate, array $data, User $actor): CandidateInterview
    {
        return DB::transaction(function () use ($candidate, $data, $actor): CandidateInterview {
            $locked = Candidate::query()->lockForUpdate()->findOrFail($candidate->getKey());

            if (! in_array($locked->status, self::SCHEDULABLE, true)) {
                throw ValidationException::withMessages(['candidate' => 'Interviews can only be scheduled for shortlisted or interviewed candidates.']);
            }

            $this->assertSlotFree($data['interviewer_id'] ?? null, Carbon::parse($data['scheduled_at']), (int) ($data['duration_minutes'] ?? 60));

            $round = ((int) $locked->interviews()->max('round')) + 1;
            $interview = CandidateInterview::query()->create([...$data, 'candidate_id' => $locked->getKey(), 'round' => $round, 'status' => InterviewStatus::Scheduled->value]);
            $this->candidates->move($locked, CandidateStatus::InterviewScheduled->value, $actor, "Round {$round} scheduled");
            $this->auditLogger->record($actor, 'hrms.interview.scheduled', $interview, [], $interview->only(['candidate_id', 'round', 'scheduled_at', 'interviewer_id']));

            $interview->load('interviewer.user');

            if ($interview->interviewer !== null) {
                app(HrmsNotifier::class)->send(app(HrmsNotifier::class)->employee($interview->interviewer), 'interview.scheduled', ['candidate' => $locked->full_name, 'round' => $round, 'when' => Carbon::parse($interview->scheduled_at)->format('d M Y H:i')], ['interview_id' => $interview->getKey()], $actor);
            }

            return $interview->load('interviewer:id,employee_code,first_name,last_name');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CandidateInterview $interview, array $data, User $actor): CandidateInterview
    {
        if ($interview->status !== InterviewStatus::Scheduled->value) {
            throw ValidationException::withMessages(['status' => 'Only a scheduled interview can be rescheduled.']);
        }

        $this->assertSlotFree(
            array_key_exists('interviewer_id', $data) ? $data['interviewer_id'] : $interview->interviewer_id,
            Carbon::parse($data['scheduled_at'] ?? $interview->scheduled_at),
            (int) ($data['duration_minutes'] ?? $interview->duration_minutes),
            $interview,
        );
        $old = $interview->only(['scheduled_at', 'interviewer_id', 'mode', 'location']);
        $interview->update($data);
        $this->auditLogger->record($actor, 'hrms.interview.updated', $interview, $old, $interview->only(array_keys($old)));

        return $interview->refresh()->load('interviewer:id,employee_code,first_name,last_name');
    }

    public function cancel(CandidateInterview $interview, User $actor): void
    {
        DB::transaction(function () use ($interview, $actor): void {
            if ($interview->status !== InterviewStatus::Scheduled->value) {
                throw ValidationException::withMessages(['status' => 'Only a scheduled interview can be cancelled.']);
            }

            $interview->update(['status' => InterviewStatus::Cancelled->value]);
            $candidate = Candidate::query()->lockForUpdate()->find($interview->candidate_id);

            if ($candidate?->status === CandidateStatus::InterviewScheduled->value && ! $candidate->interviews()->where('status', InterviewStatus::Scheduled->value)->exists()) {
                $fallback = $candidate->interviews()->where('status', InterviewStatus::Completed->value)->exists() ? CandidateStatus::Interviewed : CandidateStatus::Shortlisted;
                $candidate->update(['status' => $fallback->value]);
                $this->candidates->recordHistory($candidate, CandidateStatus::InterviewScheduled->value, $fallback->value, 'Interview cancelled', $actor);
            }

            $this->auditLogger->record($actor, 'hrms.interview.cancelled', $interview, [], ['status' => 'cancelled']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordFeedback(CandidateInterview $interview, array $data, User $actor): CandidateInterview
    {
        return DB::transaction(function () use ($interview, $data, $actor): CandidateInterview {
            if ($interview->status !== InterviewStatus::Scheduled->value) {
                throw ValidationException::withMessages(['status' => 'Feedback can only be given for a scheduled interview.']);
            }

            $interview->update([...$data, 'status' => InterviewStatus::Completed->value, 'completed_at' => now()]);
            $candidate = Candidate::query()->lockForUpdate()->find($interview->candidate_id);

            if ($candidate->status === CandidateStatus::InterviewScheduled->value && ! $candidate->interviews()->where('status', InterviewStatus::Scheduled->value)->exists()) {
                $this->candidates->move($candidate, CandidateStatus::Interviewed->value, $actor, "Round {$interview->round} completed");
            }

            $this->auditLogger->record($actor, 'hrms.interview.feedback', $interview, [], ['rating' => $interview->rating, 'recommendation' => $interview->recommendation]);

            return $interview->refresh()->load('interviewer:id,employee_code,first_name,last_name');
        });
    }

    private function assertSlotFree(?int $interviewerId, Carbon $start, int $minutes, ?CandidateInterview $ignore = null): void
    {
        if ($interviewerId === null) {
            return;
        }

        $end = $start->copy()->addMinutes($minutes);
        $clash = CandidateInterview::query()
            ->where('interviewer_id', $interviewerId)
            ->where('status', InterviewStatus::Scheduled->value)
            ->whereBetween('scheduled_at', [$start->copy()->subHours(12), $end])
            ->when($ignore, fn (Builder $query) => $query->whereKeyNot($ignore->getKey()))
            ->get()
            ->contains(fn (CandidateInterview $other): bool => $other->scheduled_at->lt($end) && $other->scheduled_at->copy()->addMinutes($other->duration_minutes)->gt($start));

        if ($clash) {
            throw ValidationException::withMessages(['interviewer_id' => 'The interviewer already has an interview in this time slot.']);
        }
    }
}
