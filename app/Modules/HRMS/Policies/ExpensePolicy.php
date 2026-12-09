<?php

namespace App\Modules\HRMS\Policies;

use App\Models\User;
use App\Modules\HRMS\Models\Expense;
use App\Modules\HRMS\Support\EmployeeAccess;

class ExpensePolicy
{
    public function __construct(private EmployeeAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('hrms.expenses.view');
    }

    public function view(User $user, Expense $expense): bool
    {
        return $this->viewAny($user) && $this->access->canSee($user, $expense->employee);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('hrms.expenses.create');
    }

    public function update(User $user, Expense $expense): bool
    {
        return $user->hasPermissionTo('hrms.expenses.update') && $this->access->isSelf($user, $expense->employee);
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $this->update($user, $expense);
    }

    public function submit(User $user, Expense $expense): bool
    {
        return $this->create($user) && $this->access->isSelf($user, $expense->employee);
    }

    public function decide(User $user, Expense $expense): bool
    {
        return ($user->hasPermissionTo('hrms.expenses.approve') || $user->hasPermissionTo('hrms.expenses.finance')) && $this->access->canSee($user, $expense->employee);
    }

    public function pay(User $user, Expense $expense): bool
    {
        return $user->hasPermissionTo('hrms.expenses.pay') && $this->access->inHrScope($user, $expense->employee);
    }

    public function export(User $user): bool
    {
        return $user->hasPermissionTo('hrms.expenses.export');
    }
}
