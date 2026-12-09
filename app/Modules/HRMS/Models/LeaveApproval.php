<?php

namespace App\Modules\HRMS\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['application_id', 'level', 'level_role', 'approver_id', 'action', 'note', 'acted_at'])]
class LeaveApproval extends Model
{
    protected $table = 'hrms_leave_approvals';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['acted_at' => 'datetime'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(LeaveApplication::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
