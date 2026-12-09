<?php

namespace App\Modules\HRMS\Support;

use App\Models\User;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Employee;
use Illuminate\Database\Eloquent\Builder;

/**
 * Row-level access for employee records:
 *  - HR users see employees inside their company/branch scope,
 *  - managers additionally see their reporting tree and the departments they head,
 *  - every user can see their own record.
 */
class EmployeeAccess
{
    /** @var array<int, Employee|null> */
    private array $employees = [];

    /** @var array<int, list<int>> */
    private array $teams = [];

    public function __construct(private HrmsAccessScope $scope) {}

    public function currentEmployee(User $user): ?Employee
    {
        if (! array_key_exists($user->getKey(), $this->employees)) {
            $this->employees[$user->getKey()] = Employee::query()->where('user_id', $user->getKey())->first();
        }

        return $this->employees[$user->getKey()];
    }

    public function isSelf(User $user, Employee $employee): bool
    {
        return $employee->user_id !== null && $employee->user_id === $user->getKey();
    }

    /**
     * Employee IDs a manager is responsible for (reporting tree plus headed departments).
     *
     * @return list<int>
     */
    public function teamIds(Employee $manager): array
    {
        if (isset($this->teams[$manager->getKey()])) {
            return $this->teams[$manager->getKey()];
        }

        $known = [$manager->getKey() => true];
        $frontier = [$manager->getKey()];

        for ($depth = 0; $depth < 12 && $frontier !== []; $depth++) {
            $children = Employee::query()
                ->where(fn (Builder $query) => $query->whereIn('reporting_manager_id', $frontier)->orWhereIn('secondary_manager_id', $frontier))
                ->pluck('id')->map(fn ($id): int => (int) $id)->all();
            $frontier = array_values(array_filter($children, fn (int $id): bool => ! isset($known[$id])));
            foreach ($frontier as $id) {
                $known[$id] = true;
            }
        }

        $headed = Department::query()->where('head_employee_id', $manager->getKey())->pluck('id');

        if ($headed->isNotEmpty()) {
            foreach (Employee::query()->whereIn('department_id', $headed)->pluck('id') as $id) {
                $known[(int) $id] = true;
            }
        }

        unset($known[$manager->getKey()]);

        return $this->teams[$manager->getKey()] = array_keys($known);
    }

    /**
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    public function constrain(Builder $query, User $user): Builder
    {
        if ($this->scope->isUnrestricted($user)) {
            return $query;
        }

        $me = $this->currentEmployee($user);
        $ids = $me === null ? [] : [$me->getKey(), ...$this->teamIds($me)];

        return $query->where(function (Builder $visible) use ($user, $ids): void {
            $visible->where(fn (Builder $scoped) => $this->scope->constrain($scoped, $user, 'company_id', 'branch_id'));

            if ($ids !== []) {
                $visible->orWhereIn('id', $ids);
            }
        });
    }

    /** Whether the employee falls inside the user's HR company/branch scope (not merely their team). */
    public function inHrScope(User $user, Employee $employee): bool
    {
        return $this->scope->allows($user, $employee->company_id, $employee->branch_id);
    }

    public function canSee(User $user, Employee $employee): bool
    {
        if ($this->isSelf($user, $employee) || $this->inHrScope($user, $employee)) {
            return true;
        }

        $me = $this->currentEmployee($user);

        return $me !== null && in_array($employee->getKey(), $this->teamIds($me), true);
    }
}
