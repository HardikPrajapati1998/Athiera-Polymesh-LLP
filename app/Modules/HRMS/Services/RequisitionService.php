<?php

namespace App\Modules\HRMS\Services;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Enums\CandidateStatus;
use App\Modules\HRMS\Enums\RequisitionStatus;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\JobRequisition;
use App\Modules\HRMS\Support\HrmsAccessScope;
use App\Modules\HRMS\Support\NumberSequence;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequisitionService extends ResourceService
{
    /** @var array<string, array{from: list<RequisitionStatus>, to: RequisitionStatus}> */
    private const TRANSITIONS = [
        'submit' => ['from' => [RequisitionStatus::Draft, RequisitionStatus::Rejected], 'to' => RequisitionStatus::PendingApproval],
        'approve' => ['from' => [RequisitionStatus::PendingApproval], 'to' => RequisitionStatus::Approved],
        'reject' => ['from' => [RequisitionStatus::PendingApproval], 'to' => RequisitionStatus::Rejected],
        'close' => ['from' => [RequisitionStatus::Approved], 'to' => RequisitionStatus::Closed],
    ];

    public function __construct(AuditLogger $auditLogger, HrmsAccessScope $scope, private NumberSequence $sequence)
    {
        parent::__construct($auditLogger, $scope);
    }

    protected function model(): string
    {
        return JobRequisition::class;
    }

    protected function auditKey(): string
    {
        return 'requisition';
    }

    protected function searchable(): array
    {
        return ['requisition_code', 'title'];
    }

    protected function filterable(): array
    {
        return ['status', 'company_id', 'department_id'];
    }

    protected function relations(): array
    {
        return ['company:id,name,code', 'branch:id,name,code', 'department:id,name,code', 'designation:id,name'];
    }

    protected function scopedQuery(User $user): Builder
    {
        return $this->scope->constrain(JobRequisition::query(), $user, 'company_id', 'branch_id');
    }

    protected function counts(): array
    {
        return ['candidates'];
    }

    protected function ordering(Builder $query): Builder
    {
        return $query->withCount(['candidates as hired_count' => fn (Builder $candidates) => $candidates->where('status', CandidateStatus::Hired->value)])->latest('id');
    }

    public function show(Model $model): Model
    {
        return parent::show($model)->loadCount(['candidates as hired_count' => fn (Builder $candidates) => $candidates->where('status', CandidateStatus::Hired->value)]);
    }

    protected function prepareCreate(array $data, User $actor): array
    {
        return [...$data, 'requisition_code' => $this->sequence->next('requisition', 'REQ-', 4), 'requested_by' => $actor->getKey(), 'status' => RequisitionStatus::Draft->value];
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $get = fn (string $key) => array_key_exists($key, $data) ? $data[$key] : $model?->{$key};
        $companyId = (int) $get('company_id');
        $branchId = $get('branch_id');

        if (! $this->scope->allows($actor, $companyId, $branchId)) {
            throw new AuthorizationException('You do not have access to this company or branch.');
        }

        if ($model !== null && ! in_array($model->status, [RequisitionStatus::Draft->value, RequisitionStatus::Rejected->value], true)) {
            throw ValidationException::withMessages(['status' => 'Only draft or rejected requisitions can be edited.']);
        }

        if ($branchId !== null && ! Branch::query()->whereKey($branchId)->where('company_id', $companyId)->exists()) {
            throw ValidationException::withMessages(['branch_id' => 'The branch must belong to the selected company.']);
        }

        if (! Department::query()->whereKey($get('department_id'))->where('company_id', $companyId)->exists()) {
            throw ValidationException::withMessages(['department_id' => 'The department must belong to the selected company.']);
        }

        $designation = Designation::query()->whereKey($get('designation_id'))->where('company_id', $companyId)->first();

        if ($designation === null || ($designation->department_id !== null && $designation->department_id !== (int) $get('department_id'))) {
            throw ValidationException::withMessages(['designation_id' => 'The designation must belong to the selected company and department.']);
        }
    }

    protected function assertDeletable(Model $model): void
    {
        if (! in_array($model->status, [RequisitionStatus::Draft->value, RequisitionStatus::Rejected->value], true) || $model->candidates()->exists()) {
            throw ValidationException::withMessages(['status' => 'Only draft or rejected requisitions without candidates can be deleted.']);
        }
    }

    public function transition(JobRequisition $requisition, string $action, User $actor, ?string $note = null): JobRequisition
    {
        $rule = self::TRANSITIONS[$action];

        return DB::transaction(function () use ($requisition, $action, $rule, $actor, $note): JobRequisition {
            $locked = JobRequisition::query()->lockForUpdate()->findOrFail($requisition->getKey());
            $from = $locked->status;

            if (! in_array(RequisitionStatus::from($from), $rule['from'], true)) {
                throw ValidationException::withMessages(['status' => "A {$from} requisition cannot be moved by '{$action}'."]);
            }

            if ($action === 'approve' && $locked->requested_by === $actor->getKey() && ! app(PermissionService::class)->isSuperAdministrator($actor)) {
                throw ValidationException::withMessages(['status' => 'You cannot approve a requisition you raised.']);
            }

            if ($action === 'reject' && blank($note)) {
                throw ValidationException::withMessages(['note' => 'A reason is required to reject a requisition.']);
            }

            $changes = ['status' => $rule['to']->value, 'decision_note' => $note];

            if (in_array($action, ['approve', 'reject'], true)) {
                $changes += ['approved_by' => $actor->getKey(), 'approved_at' => now()];
            }

            $locked->update($changes);
            $this->auditLogger->record($actor, "hrms.requisition.{$action}", $locked, ['status' => $from], ['status' => $locked->status], ['note' => $note]);

            return $this->show($locked);
        });
    }

    public function filledCount(JobRequisition $requisition): int
    {
        return $requisition->candidates()->where('status', CandidateStatus::Hired->value)->count();
    }
}
