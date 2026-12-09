<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Database\Eloquent\Model;

class CompanyPolicy extends HrmsResourcePolicy
{
    public function __construct(private HrmsAccessScope $scope) {}

    protected function resource(): string
    {
        return 'companies';
    }

    protected function inScope(User $user, Model $model): bool
    {
        return $this->scope->allows($user, $model->getKey());
    }

    /** Only users with unrestricted HR scope may register a new company. */
    public function create(User $user): bool
    {
        return parent::create($user) && $this->scope->isUnrestricted($user);
    }
}
