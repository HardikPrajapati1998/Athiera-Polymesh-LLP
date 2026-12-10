<?php

namespace App\Modules\HRMS\Support;

use App\Core\Access\PermissionService;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\UserScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Resolves the company/branch data scope of a user.
 *
 * Super administrators and users holding an "all companies" scope row are unrestricted.
 * Everyone else sees only the companies and branches listed in hrms_user_scopes; a user
 * with no scope rows sees no scoped HR data at all.
 */
class HrmsAccessScope
{
    /** @var array<int, Collection<int, UserScope>|null> */
    private array $cache = [];

    public function __construct(private PermissionService $permissions) {}

    public function isUnrestricted(User $user): bool
    {
        return $this->scopesFor($user) === null;
    }

    /**
     * Whether the user may access a record belonging to the given company and branch.
     */
    public function allows(User $user, ?int $companyId, ?int $branchId = null): bool
    {
        $scopes = $this->scopesFor($user);

        if ($scopes === null) {
            return true;
        }

        return $scopes->contains(fn (UserScope $scope): bool => $scope->company_id === $companyId
            && ($scope->branch_id === null || $branchId === null || $scope->branch_id === $branchId));
    }

    /**
     * Restrict a query to the user's scope. For tables without a branch column pass only $companyColumn.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function constrain(Builder $query, User $user, string $companyColumn, ?string $branchColumn = null): Builder
    {
        $scopes = $this->scopesFor($user);

        if ($scopes === null) {
            return $query;
        }

        if ($scopes->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $scoped) use ($scopes, $companyColumn, $branchColumn): void {
            foreach ($scopes as $scope) {
                $scoped->orWhere(function (Builder $inner) use ($scope, $companyColumn, $branchColumn): void {
                    $inner->where($companyColumn, $scope->company_id);

                    if ($branchColumn !== null && $scope->branch_id !== null) {
                        $inner->where($branchColumn, $scope->branch_id);
                    }
                });
            }
        });
    }

    public function flush(?User $user = null): void
    {
        if ($user === null) {
            $this->cache = [];

            return;
        }

        unset($this->cache[$user->getKey()]);
    }

    /**
     * @return Collection<int, UserScope>|null null means unrestricted
     */
    /**
     * Like constrain(), but a user with an employee record also sees reference data (leave types, shifts, categories and the like) of their own company,
     * which they need to fill in their own requests even though they hold no company scope.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function constrainWithOwnCompany(Builder $query, User $user, string $companyColumn): Builder
    {
        $own = Employee::query()->where('user_id', $user->getKey())->value('company_id');

        return $query->where(function (Builder $visible) use ($user, $companyColumn, $own): void {
            $this->constrain($visible, $user, $companyColumn);

            if ($own !== null) {
                $visible->orWhere($companyColumn, $own);
            }
        });
    }

    private function scopesFor(User $user): ?Collection
    {
        if (array_key_exists($user->getKey(), $this->cache)) {
            return $this->cache[$user->getKey()];
        }

        if ($this->permissions->isSuperAdministrator($user)) {
            return $this->cache[$user->getKey()] = null;
        }

        $scopes = UserScope::query()->where('user_id', $user->getKey())->get();

        return $this->cache[$user->getKey()] = $scopes->contains(fn (UserScope $scope): bool => $scope->company_id === null)
            ? null
            : $scopes;
    }
}
