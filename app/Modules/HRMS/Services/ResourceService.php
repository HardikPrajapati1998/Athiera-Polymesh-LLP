<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Shared list/create/update/delete behaviour (scoping, filtering, audit, transactions) for HRMS master data.
 */
abstract class ResourceService
{
    public function __construct(protected AuditLogger $auditLogger, protected HrmsAccessScope $scope) {}

    /** @return class-string<Model> */
    abstract protected function model(): string;

    /** Audit action segment, e.g. "company" gives hrms.company.created. */
    abstract protected function auditKey(): string;

    /** @return list<string> */
    abstract protected function searchable(): array;

    /** @return Builder<Model> */
    abstract protected function scopedQuery(User $user): Builder;

    /** @return list<string> */
    protected function filterable(): array
    {
        return ['is_active'];
    }

    /** @return list<string> */
    protected function relations(): array
    {
        return [];
    }

    /** @return list<string> */
    protected function counts(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function assertWritable(User $actor, array $data, ?Model $model = null): void {}

    protected function assertDeletable(Model $model): void {}

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    protected function ordering(Builder $query): Builder
    {
        return $query->orderBy('name')->orderBy('id');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function prepareCreate(array $data, User $actor): array
    {
        return $data;
    }

    protected function afterCreate(Model $model, User $actor): void {}

    /**
     * Hook for extra list filters beyond the simple column filters.
     *
     * @param  Builder<Model>  $query
     * @param  array<string, mixed>  $params
     */
    protected function refine(Builder $query, User $user, array $params): void {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $perPage = min(max((int) ($params['per_page'] ?? 25), 1), 100);

        return $this->ordering($this->filteredQuery($user, $params))->paginate($perPage);
    }

    /**
     * The scoped, searched and filtered query behind both the list and exports.
     *
     * @param  array<string, mixed>  $params
     * @return Builder<Model>
     */
    protected function filteredQuery(User $user, array $params): Builder
    {
        $query = $this->scopedQuery($user)->with($this->relations())->withCount($this->counts());

        if (filled($params['search'] ?? null)) {
            $search = trim((string) $params['search']);
            $query->where(function (Builder $nested) use ($search): void {
                foreach ($this->searchable() as $column) {
                    $nested->orWhere($column, 'like', '%'.addcslashes($search, '%_\\').'%');
                }
            });
        }

        foreach ($this->filterable() as $column) {
            if (array_key_exists($column, $params) && $params[$column] !== '' && $params[$column] !== null) {
                $value = $column === 'is_active' ? filter_var($params[$column], FILTER_VALIDATE_BOOLEAN) : $params[$column];
                $query->where($column, $value);
            }
        }

        $this->refine($query, $user, $params);

        return $query;
    }

    public function show(Model $model): Model
    {
        return $model->load($this->relations())->loadCount($this->counts());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Model
    {
        return DB::transaction(function () use ($data, $actor): Model {
            $this->assertWritable($actor, $data);
            $model = ($this->model())::query()->create($this->prepareCreate($data, $actor));
            $this->afterCreate($model, $actor);
            $this->auditLogger->record($actor, "hrms.{$this->auditKey()}.created", $model, [], $model->only($model->getFillable()));

            return $model->load($this->relations())->loadCount($this->counts());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Model $model, array $data, User $actor): Model
    {
        return DB::transaction(function () use ($model, $data, $actor): Model {
            $this->assertWritable($actor, $data, $model);
            $oldValues = $model->only($model->getFillable());
            $model->update($data);
            $this->auditLogger->record($actor, "hrms.{$this->auditKey()}.updated", $model, $oldValues, $model->only($model->getFillable()));

            return $model->refresh()->load($this->relations())->loadCount($this->counts());
        });
    }

    public function delete(Model $model, User $actor): void
    {
        DB::transaction(function () use ($model, $actor): void {
            $this->assertDeletable($model);
            $oldValues = $model->only($model->getFillable());
            $model->delete();
            $this->auditLogger->record($actor, "hrms.{$this->auditKey()}.deleted", $model, $oldValues);
        });
    }
}
