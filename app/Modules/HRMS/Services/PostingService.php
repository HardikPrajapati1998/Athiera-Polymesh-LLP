<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Enums\RequisitionStatus;
use App\Modules\HRMS\Models\JobPosting;
use App\Modules\HRMS\Models\JobRequisition;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PostingService extends ResourceService
{
    protected function model(): string
    {
        return JobPosting::class;
    }

    protected function auditKey(): string
    {
        return 'posting';
    }

    protected function searchable(): array
    {
        return ['title', 'location', 'channel'];
    }

    protected function filterable(): array
    {
        return ['status', 'company_id', 'requisition_id'];
    }

    protected function relations(): array
    {
        return ['requisition:id,requisition_code,title,status,vacancies'];
    }

    protected function scopedQuery(User $user): Builder
    {
        return $this->scope->constrain(JobPosting::query(), $user, 'company_id');
    }

    protected function ordering(Builder $query): Builder
    {
        return $query->latest('id');
    }

    protected function prepareCreate(array $data, User $actor): array
    {
        $requisition = JobRequisition::query()->findOrFail($data['requisition_id']);

        return [...$data, 'company_id' => $requisition->company_id, 'status' => 'draft'];
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $requisition = JobRequisition::query()->findOrFail($data['requisition_id'] ?? $model->requisition_id);

        if (! $this->scope->allows($actor, $requisition->company_id, $requisition->branch_id)) {
            throw new AuthorizationException('You do not have access to this requisition.');
        }

        if ($model === null && $requisition->status !== RequisitionStatus::Approved->value) {
            throw ValidationException::withMessages(['requisition_id' => 'Jobs can only be posted against an approved requisition.']);
        }

        if ($model !== null && isset($data['requisition_id']) && (int) $data['requisition_id'] !== $model->requisition_id) {
            throw ValidationException::withMessages(['requisition_id' => 'The requisition of a posting cannot be changed.']);
        }
    }

    public function publish(JobPosting $posting, User $actor): JobPosting
    {
        return DB::transaction(function () use ($posting, $actor): JobPosting {
            if ($posting->status === 'published' || $posting->requisition->status !== RequisitionStatus::Approved->value) {
                throw ValidationException::withMessages(['status' => 'Only a draft posting of an approved requisition can be published.']);
            }

            $posting->update(['status' => 'published', 'posted_at' => now()]);
            $this->auditLogger->record($actor, 'hrms.posting.published', $posting, ['status' => 'draft'], ['status' => 'published']);

            return $this->show($posting);
        });
    }

    public function close(JobPosting $posting, User $actor): JobPosting
    {
        if ($posting->status !== 'published') {
            throw ValidationException::withMessages(['status' => 'Only a published posting can be closed.']);
        }

        $posting->update(['status' => 'closed']);
        $this->auditLogger->record($actor, 'hrms.posting.closed', $posting, ['status' => 'published'], ['status' => 'closed']);

        return $this->show($posting);
    }
}
