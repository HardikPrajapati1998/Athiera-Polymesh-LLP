<?php

namespace App\Modules\HRMS\Services;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Enums\CandidateStatus;
use App\Modules\HRMS\Enums\OfferStatus;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Candidate;
use App\Modules\HRMS\Models\CandidateOffer;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OfferService
{
    private const OPEN = ['draft', 'pending_approval', 'approved', 'sent', 'accepted'];

    public function __construct(private AuditLogger $auditLogger, private HrmsAccessScope $scope, private CandidateService $candidates, private PermissionService $permissions) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = CandidateOffer::query()
            ->with(['candidate:id,candidate_code,first_name,last_name,requisition_id', 'department:id,name', 'designation:id,name'])
            ->whereHas('candidate', fn (Builder $candidate) => $this->scope->constrain($candidate, $user, 'company_id'));

        foreach (['status', 'candidate_id'] as $column) {
            if (filled($params[$column] ?? null)) {
                $query->where($column, $params[$column]);
            }
        }

        return $query->latest('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Candidate $candidate, array $data, User $actor): CandidateOffer
    {
        return DB::transaction(function () use ($candidate, $data, $actor): CandidateOffer {
            $locked = Candidate::query()->lockForUpdate()->findOrFail($candidate->getKey());

            if ($locked->status !== CandidateStatus::Selected->value) {
                throw ValidationException::withMessages(['candidate' => 'An offer can only be created for a selected candidate.']);
            }

            if ($locked->offers()->whereIn('status', self::OPEN)->exists()) {
                throw ValidationException::withMessages(['candidate' => 'This candidate already has an open offer.']);
            }

            $this->assertOrganization($locked, $data);
            $offer = CandidateOffer::query()->create([...$data, 'candidate_id' => $locked->getKey(), 'status' => OfferStatus::Draft->value]);
            $this->auditLogger->record($actor, 'hrms.offer.created', $offer, [], $this->auditable($offer));

            return $this->fresh($offer);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CandidateOffer $offer, array $data, User $actor): CandidateOffer
    {
        if ($offer->status !== OfferStatus::Draft->value) {
            throw ValidationException::withMessages(['status' => 'Only a draft offer can be edited.']);
        }

        $this->assertOrganization($offer->candidate, $data + $offer->only(['branch_id', 'department_id', 'designation_id']));
        $old = $this->auditable($offer);
        $offer->update($data);
        $this->auditLogger->record($actor, 'hrms.offer.updated', $offer, $old, $this->auditable($offer));

        return $this->fresh($offer);
    }

    /**
     * Offer lifecycle: submit, approve, reject, send, accept, decline, withdraw.
     */
    public function transition(CandidateOffer $offer, string $action, User $actor, ?string $note = null): CandidateOffer
    {
        return DB::transaction(function () use ($offer, $action, $actor, $note): CandidateOffer {
            $locked = CandidateOffer::query()->lockForUpdate()->findOrFail($offer->getKey());
            $candidate = Candidate::query()->lockForUpdate()->findOrFail($locked->candidate_id);
            $from = $locked->status;
            $allowed = [
                'submit' => [['draft'], 'pending_approval'],
                'approve' => [['pending_approval'], 'approved'],
                'reject' => [['pending_approval'], 'withdrawn'],
                'send' => [['approved'], 'sent'],
                'accept' => [['sent'], 'accepted'],
                'decline' => [['sent'], 'declined'],
                'withdraw' => [['draft', 'pending_approval', 'approved', 'sent'], 'withdrawn'],
            ][$action];

            if (! in_array($from, $allowed[0], true)) {
                throw ValidationException::withMessages(['status' => "A {$from} offer cannot be moved by '{$action}'."]);
            }

            if ($action === 'approve' && $locked->created_by === $actor->getKey() && ! $this->permissions->isSuperAdministrator($actor)) {
                throw ValidationException::withMessages(['status' => 'You cannot approve an offer you created.']);
            }

            if (in_array($action, ['reject', 'decline'], true) && blank($note)) {
                throw ValidationException::withMessages(['note' => 'A reason is required.']);
            }

            if (in_array($action, ['send', 'accept'], true) && $locked->expires_on !== null && $locked->expires_on->isPast()) {
                throw ValidationException::withMessages(['status' => 'This offer has expired.']);
            }

            $changes = ['status' => $allowed[1]];

            match ($action) {
                'approve' => $changes += ['approved_by' => $actor->getKey(), 'approved_at' => now()],
                'send' => $changes += ['sent_at' => now()],
                'accept', 'decline' => $changes += ['responded_at' => now()],
                default => null,
            };
            $locked->update($changes);

            if ($action === 'send') {
                $this->candidates->move($candidate, CandidateStatus::Offered->value, $actor, 'Offer sent');
            } elseif ($action === 'decline') {
                $this->candidates->move($candidate, CandidateStatus::Rejected->value, $actor, 'Offer declined: '.$note);
            } elseif ($action === 'withdraw' && $candidate->status === CandidateStatus::Offered->value) {
                $this->candidates->move($candidate, CandidateStatus::Selected->value, $actor, 'Offer withdrawn');
            }

            $this->auditLogger->record($actor, "hrms.offer.{$action}", $locked, ['status' => $from], ['status' => $locked->status], ['note' => $note]);

            return $this->fresh($locked);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertOrganization(Candidate $candidate, array $data): void
    {
        $companyId = $candidate->company_id;

        if (! Branch::query()->whereKey($data['branch_id'])->where('company_id', $companyId)->exists()) {
            throw ValidationException::withMessages(['branch_id' => 'The branch must belong to the candidate\'s company.']);
        }

        if (! Department::query()->whereKey($data['department_id'])->where('company_id', $companyId)->exists()) {
            throw ValidationException::withMessages(['department_id' => 'The department must belong to the candidate\'s company.']);
        }

        $designation = Designation::query()->whereKey($data['designation_id'])->where('company_id', $companyId)->first();

        if ($designation === null || ($designation->department_id !== null && $designation->department_id !== (int) $data['department_id'])) {
            throw ValidationException::withMessages(['designation_id' => 'The designation must belong to the company and department.']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function auditable(CandidateOffer $offer): array
    {
        return $offer->only(['candidate_id', 'department_id', 'designation_id', 'joining_date', 'status']);
    }

    private function fresh(CandidateOffer $offer): CandidateOffer
    {
        return $offer->refresh()->load(['candidate:id,candidate_code,first_name,last_name', 'branch:id,name', 'department:id,name', 'designation:id,name']);
    }
}
