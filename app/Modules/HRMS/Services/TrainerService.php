<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Trainer;
use App\Modules\HRMS\Models\TrainingProgram;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Internal trainers (linked to an employee) and external trainers.
 */
class TrainerService extends ResourceService
{
    protected function model(): string
    {
        return Trainer::class;
    }

    protected function auditKey(): string
    {
        return 'trainer';
    }

    protected function searchable(): array
    {
        return ['name', 'email', 'expertise'];
    }

    protected function filterable(): array
    {
        return ['is_active', 'company_id', 'is_external'];
    }

    protected function relations(): array
    {
        return ['company:id,name,code'];
    }

    protected function scopedQuery(User $user): Builder
    {
        return $this->scope->constrainWithOwnCompany(Trainer::query(), $user, 'company_id');
    }

    protected function prepareCreate(array $data, User $actor): array
    {
        $data['is_external'] ??= blank($data['employee_id'] ?? null);

        return $this->withEmployeeName($data);
    }

    public function update(Model $model, array $data, User $actor): Model
    {
        return parent::update($model, $this->withEmployeeName($data), $actor);
    }

    /**
     * An internal trainer takes the linked employee's name and is never external.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withEmployeeName(array $data): array
    {
        if (filled($data['employee_id'] ?? null)) {
            $data['name'] = Employee::query()->findOrFail($data['employee_id'])->full_name;
            $data['is_external'] = false;
        }

        return $data;
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        if (filled($data['employee_id'] ?? null) && Employee::query()->where('company_id', $companyId)->whereKey($data['employee_id'])->doesntExist()) {
            throw ValidationException::withMessages(['employee_id' => 'Choose an employee of the same company.']);
        }

        if (($data['is_external'] ?? $model?->is_external) === false && blank($data['employee_id'] ?? $model?->employee_id)) {
            throw ValidationException::withMessages(['employee_id' => 'An internal trainer must be linked to an employee.']);
        }
    }

    protected function assertDeletable(Model $model): void
    {
        if (TrainingProgram::query()->where('trainer_id', $model->getKey())->exists()) {
            throw ValidationException::withMessages(['trainer' => 'Programs use this trainer; deactivate them instead.']);
        }
    }
}
