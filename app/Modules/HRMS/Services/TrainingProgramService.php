<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Trainer;
use App\Modules\HRMS\Models\TrainingCategory;
use App\Modules\HRMS\Models\TrainingProgram;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Training programs: drafted by HR, published to employees, then completed or cancelled.
 */
class TrainingProgramService extends ResourceService
{
    public function __construct(AuditLogger $auditLogger, HrmsAccessScope $scope, private EmployeeAccess $access)
    {
        parent::__construct($auditLogger, $scope);
    }

    protected function model(): string
    {
        return TrainingProgram::class;
    }

    protected function auditKey(): string
    {
        return 'training-program';
    }

    protected function searchable(): array
    {
        return ['title', 'location'];
    }

    protected function filterable(): array
    {
        return ['status', 'company_id', 'category_id', 'trainer_id', 'mode', 'is_mandatory'];
    }

    protected function relations(): array
    {
        return ['company:id,name,code', 'category:id,name,code', 'trainer:id,name,is_external'];
    }

    protected function ordering(Builder $query): Builder
    {
        return $query->orderByDesc('start_date')->orderByDesc('id');
    }

    /**
     * HR sees programs of their companies; everybody else sees the published programs of their own company.
     */
    protected function scopedQuery(User $user): Builder
    {
        $own = $this->access->currentEmployee($user)?->company_id;

        return TrainingProgram::query()->where(function (Builder $visible) use ($user, $own): void {
            $visible->where(fn (Builder $hr) => $this->scope->constrain($hr, $user, 'company_id'));

            if ($own !== null) {
                $visible->orWhere(fn (Builder $open) => $open->where('company_id', $own)->whereIn('status', ['published', 'completed']));
            }
        });
    }

    /**
     * Supports "mine" (programs I am enrolled in), a date window for the calendar and the enrolled count.
     *
     * @param  array<string, mixed>  $params
     */
    protected function refine(Builder $query, User $user, array $params): void
    {
        $query->withCount(['enrollments as enrolled_count' => fn (Builder $enrolled) => $enrolled->where('status', '!=', 'cancelled')]);

        if (filter_var($params['mine'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereHas('enrollments', fn (Builder $enrolled) => $enrolled->where('employee_id', $this->access->currentEmployee($user)?->getKey() ?? 0)->where('status', '!=', 'cancelled'));
        }

        if (filled($params['from'] ?? null)) {
            $query->whereDate('end_date', '>=', Carbon::parse($params['from'])->toDateString());
        }

        if (filled($params['to'] ?? null)) {
            $query->whereDate('start_date', '<=', Carbon::parse($params['to'])->toDateString());
        }
    }

    public function show(Model $model): Model
    {
        return parent::show($model)->loadCount(['enrollments as enrolled_count' => fn (Builder $enrolled) => $enrolled->where('status', '!=', 'cancelled')]);
    }

    /**
     * Programs overlapping a window, oldest first, for the training calendar.
     *
     * @return Collection<int, TrainingProgram>
     */
    public function calendar(User $user, Carbon $from, Carbon $to): Collection
    {
        return $this->scopedQuery($user)->with($this->relations())->where('status', '!=', 'cancelled')->where(fn (Builder $visible) => $visible->where('status', '!=', 'draft')->orWhere(fn (Builder $hr) => $this->scope->constrain($hr, $user, 'company_id')))
            ->whereDate('end_date', '>=', $from->toDateString())->whereDate('start_date', '<=', $to->toDateString())
            ->withCount(['enrollments as enrolled_count' => fn (Builder $enrolled) => $enrolled->where('status', '!=', 'cancelled')])
            ->orderBy('start_date')->orderBy('id')->get();
    }

    protected function prepareCreate(array $data, User $actor): array
    {
        return [...$data, 'status' => 'draft'];
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        if ($model !== null && in_array($model->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => 'A completed or cancelled program can no longer be edited.']);
        }

        $start = Carbon::parse($data['start_date'] ?? $model?->start_date);
        $end = Carbon::parse($data['end_date'] ?? $model?->end_date);

        if ($end->lt($start)) {
            throw ValidationException::withMessages(['end_date' => 'The program must end on or after its start date.']);
        }

        if ($start->diffInDays($end) > 180) {
            throw ValidationException::withMessages(['end_date' => 'A program cannot run for more than 180 days.']);
        }

        if (isset($data['category_id']) && TrainingCategory::query()->where('company_id', $companyId)->where('is_active', true)->whereKey($data['category_id'])->doesntExist()) {
            throw ValidationException::withMessages(['category_id' => 'Choose an active category of the same company.']);
        }

        if (filled($data['trainer_id'] ?? null) && Trainer::query()->where('company_id', $companyId)->where('is_active', true)->whereKey($data['trainer_id'])->doesntExist()) {
            throw ValidationException::withMessages(['trainer_id' => 'Choose an active trainer of the same company.']);
        }

        if ($model !== null && isset($data['capacity']) && $data['capacity'] < $this->enrolled($model)) {
            throw ValidationException::withMessages(['capacity' => 'The capacity cannot be lower than the number of enrolled employees.']);
        }
    }

    protected function assertDeletable(Model $model): void
    {
        if ($model->status !== 'draft' || $model->enrollments()->exists()) {
            throw ValidationException::withMessages(['status' => 'Only a draft program without enrollments can be deleted.']);
        }
    }

    public function enrolled(TrainingProgram $program): int
    {
        return $program->enrollments()->where('status', '!=', 'cancelled')->count();
    }

    public function publish(TrainingProgram $program, User $actor): TrainingProgram
    {
        return $this->transition($program, $actor, 'draft', 'published', 'publish', function (TrainingProgram $locked): void {
            if ($locked->end_date->isPast() && ! $locked->end_date->isToday()) {
                throw ValidationException::withMessages(['end_date' => 'A program that already ended cannot be published.']);
            }
        });
    }

    /**
     * Closes a published program. Employees still "enrolled" must be resolved first.
     */
    public function complete(TrainingProgram $program, User $actor): TrainingProgram
    {
        return $this->transition($program, $actor, 'published', 'completed', 'complete', function (TrainingProgram $locked): void {
            if ($locked->start_date->isFuture()) {
                throw ValidationException::withMessages(['status' => 'A program that has not started cannot be completed.']);
            }

            if ($locked->enrollments()->where('status', 'enrolled')->exists()) {
                throw ValidationException::withMessages(['status' => 'Record a result for every enrolled employee before completing the program.']);
            }
        });
    }

    public function cancel(TrainingProgram $program, User $actor): TrainingProgram
    {
        $cancelled = 0;
        $result = DB::transaction(function () use ($program, $actor, &$cancelled): TrainingProgram {
            $locked = TrainingProgram::query()->lockForUpdate()->findOrFail($program->getKey());

            if (! in_array($locked->status, ['draft', 'published'], true)) {
                throw ValidationException::withMessages(['status' => 'Only a draft or published program can be cancelled.']);
            }

            $this->authorizeCompany($actor, $locked);
            $cancelled = $locked->enrollments()->where('status', 'enrolled')->update(['status' => 'cancelled']);
            $locked->update(['status' => 'cancelled']);
            $this->auditLogger->record($actor, 'hrms.training-program.cancelled', $locked, ['status' => $program->status], ['status' => 'cancelled', 'enrollments_cancelled' => $cancelled]);

            return $locked;
        });

        return $this->show($result);
    }

    private function transition(TrainingProgram $program, User $actor, string $from, string $to, string $verb, callable $guard): TrainingProgram
    {
        $result = DB::transaction(function () use ($program, $actor, $from, $to, $verb, $guard): TrainingProgram {
            $locked = TrainingProgram::query()->lockForUpdate()->findOrFail($program->getKey());

            if ($locked->status !== $from) {
                throw ValidationException::withMessages(['status' => "Only a {$from} program can be {$verb}d."]);
            }

            $this->authorizeCompany($actor, $locked);
            $guard($locked);
            $locked->update(['status' => $to]);
            $this->auditLogger->record($actor, "hrms.training-program.{$verb}d", $locked, ['status' => $from], ['status' => $to]);

            return $locked;
        });

        return $this->show($result);
    }

    private function authorizeCompany(User $actor, TrainingProgram $program): void
    {
        if (! $this->scope->allows($actor, $program->company_id)) {
            throw new AuthorizationException('You do not have access to this company.');
        }
    }
}
