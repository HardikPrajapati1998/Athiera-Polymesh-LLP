<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Files\DocumentService;
use App\Models\Document;
use App\Models\User;
use App\Modules\HRMS\Enums\CandidateStatus;
use App\Modules\HRMS\Enums\RequisitionStatus;
use App\Modules\HRMS\Models\Candidate;
use App\Modules\HRMS\Models\CandidateStatusHistory;
use App\Modules\HRMS\Models\JobPosting;
use App\Modules\HRMS\Models\JobRequisition;
use App\Modules\HRMS\Support\HrmsAccessScope;
use App\Modules\HRMS\Support\Masker;
use App\Modules\HRMS\Support\NumberSequence;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CandidateService extends ResourceService
{
    /** @var array<string, list<string>> */
    public const TRANSITIONS = [
        'applied' => ['shortlisted', 'rejected'],
        'shortlisted' => ['interview_scheduled', 'rejected'],
        'interview_scheduled' => ['interviewed', 'rejected'],
        'interviewed' => ['interview_scheduled', 'selected', 'rejected'],
        'selected' => ['offered', 'rejected'],
        'offered' => ['selected', 'hired', 'rejected'],
        'hired' => [],
        'rejected' => [],
    ];

    public function __construct(AuditLogger $auditLogger, HrmsAccessScope $scope, private NumberSequence $sequence, private DocumentService $documents)
    {
        parent::__construct($auditLogger, $scope);
    }

    protected function model(): string
    {
        return Candidate::class;
    }

    protected function auditKey(): string
    {
        return 'candidate';
    }

    protected function searchable(): array
    {
        return ['candidate_code', 'first_name', 'last_name', 'email', 'mobile'];
    }

    protected function filterable(): array
    {
        return ['status', 'company_id', 'requisition_id'];
    }

    protected function relations(): array
    {
        return ['requisition:id,requisition_code,title,department_id,vacancies,status', 'requisition.department:id,name', 'employee:id,employee_code,first_name,last_name'];
    }

    protected function scopedQuery(User $user): Builder
    {
        return $this->scope->constrain(Candidate::query(), $user, 'company_id');
    }

    protected function ordering(Builder $query): Builder
    {
        return $query->latest('id');
    }

    protected function prepareCreate(array $data, User $actor): array
    {
        $requisition = JobRequisition::query()->findOrFail($data['requisition_id']);

        return [...$data, 'company_id' => $requisition->company_id, 'candidate_code' => $this->sequence->next('candidate', 'CAN-', 5), 'status' => CandidateStatus::Applied->value];
    }

    protected function afterCreate(Model $model, User $actor): void
    {
        $this->recordHistory($model, null, CandidateStatus::Applied->value, 'Application received', $actor);
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $requisition = JobRequisition::query()->findOrFail($data['requisition_id'] ?? $model->requisition_id);

        if (! $this->scope->allows($actor, $requisition->company_id, $requisition->branch_id)) {
            throw new AuthorizationException('You do not have access to this requisition.');
        }

        if ($model === null && $requisition->status !== RequisitionStatus::Approved->value) {
            throw ValidationException::withMessages(['requisition_id' => 'Candidates can only be added to an approved, open requisition.']);
        }

        if ($model !== null && isset($data['requisition_id']) && (int) $data['requisition_id'] !== $model->requisition_id) {
            throw ValidationException::withMessages(['requisition_id' => 'The requisition of a candidate cannot be changed.']);
        }

        if ($model?->status === CandidateStatus::Hired->value) {
            throw ValidationException::withMessages(['status' => 'A hired candidate can no longer be edited.']);
        }

        if (isset($data['posting_id']) && ! JobPosting::query()->whereKey($data['posting_id'])->where('requisition_id', $requisition->getKey())->exists()) {
            throw ValidationException::withMessages(['posting_id' => 'The posting does not belong to this requisition.']);
        }

        $duplicate = Candidate::query()
            ->where('requisition_id', $requisition->getKey())
            ->where('email', $data['email'] ?? $model?->email)
            ->when($model, fn (Builder $query) => $query->whereKeyNot($model->getKey()))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['email' => 'This candidate has already applied for the requisition.']);
        }
    }

    protected function assertDeletable(Model $model): void
    {
        if ($model->employee_id !== null || ! in_array($model->status, ['applied', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => 'Only applied or rejected candidates can be deleted.']);
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function export(User $user, array $params): StreamedResponse
    {
        $query = $this->ordering($this->filteredQuery($user, $params));
        $this->auditLogger->record($user, 'hrms.candidate.exported', null, [], ['filters' => array_filter($params)]);

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Candidate', 'Name', 'Email', 'Mobile', 'Requisition', 'Source', 'Experience (years)', 'Status', 'Applied on']);
            $query->chunk(200, function ($candidates) use ($out): void {
                foreach ($candidates as $candidate) {
                    fputcsv($out, array_map([Masker::class, 'safeCell'], [$candidate->candidate_code, $candidate->full_name, $candidate->email, $candidate->mobile, $candidate->requisition?->requisition_code, $candidate->source, $candidate->total_experience_years, $candidate->status, $candidate->created_at?->toDateString()]));
                }
            });
            fclose($out);
        }, 'candidates.csv', ['Content-Type' => 'text/csv']);
    }

    public function show(Model $model): Model
    {
        return parent::show($model)->load(['interviews.interviewer:id,employee_code,first_name,last_name', 'offers', 'resume:id,original_name,size_bytes']);
    }

    /**
     * Moves a candidate along the pipeline; every change is validated and written to the history.
     */
    public function changeStatus(Candidate $candidate, string $to, User $actor, ?string $note = null): Candidate
    {
        return DB::transaction(function () use ($candidate, $to, $actor, $note): Candidate {
            $locked = Candidate::query()->lockForUpdate()->findOrFail($candidate->getKey());
            $this->move($locked, $to, $actor, $note);

            return $this->show($locked);
        });
    }

    /**
     * Internal transition used by interviews, offers and conversion; callers hold the row lock.
     */
    public function move(Candidate $candidate, string $to, User $actor, ?string $note = null): void
    {
        $from = $candidate->status;

        if ($from === $to) {
            return;
        }

        if (! in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
            throw ValidationException::withMessages(['status' => "A candidate cannot move from {$from} to {$to}."]);
        }

        if ($to === CandidateStatus::Rejected->value && blank($note)) {
            throw ValidationException::withMessages(['note' => 'A reason is required to reject a candidate.']);
        }

        if ($to === CandidateStatus::Offered->value && $candidate->offers()->doesntExist()) {
            throw ValidationException::withMessages(['status' => 'Create and send an offer to move the candidate to Offered.']);
        }

        $candidate->update(['status' => $to, 'rejection_reason' => $to === CandidateStatus::Rejected->value ? $note : $candidate->rejection_reason]);
        $this->recordHistory($candidate, $from, $to, $note, $actor);
        $this->auditLogger->record($actor, 'hrms.candidate.status-changed', $candidate, ['status' => $from], ['status' => $to], ['note' => $note]);
    }

    /**
     * @return Collection<int, CandidateStatusHistory>
     */
    public function history(Candidate $candidate): Collection
    {
        return $candidate->statusHistory()->get();
    }

    public function storeResume(Candidate $candidate, UploadedFile $file, User $actor): Candidate
    {
        return DB::transaction(function () use ($candidate, $file, $actor): Candidate {
            $document = $this->documents->store($file, $actor);
            $candidate->update(['resume_document_id' => $document->getKey()]);
            $this->auditLogger->record($actor, 'hrms.candidate.resume-uploaded', $candidate, [], ['document_id' => $document->getKey()]);

            return $this->show($candidate);
        });
    }

    public function resume(Candidate $candidate): ?Document
    {
        return $candidate->resume;
    }

    public function recordHistory(Model $candidate, ?string $from, string $to, ?string $note, User $actor): void
    {
        CandidateStatusHistory::query()->create([
            'candidate_id' => $candidate->getKey(), 'from_status' => $from, 'to_status' => $to, 'note' => $note, 'changed_by' => $actor->getKey(),
        ]);
    }
}
