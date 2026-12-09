<?php

namespace App\Modules\HRMS\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['expense_id', 'level', 'level_role', 'approver_id', 'action', 'note'])]
class ExpenseApproval extends Model
{
    protected $table = 'hrms_expense_approvals';

    protected function casts(): array
    {
        return [];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
