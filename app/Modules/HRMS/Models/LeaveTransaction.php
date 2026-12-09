<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'leave_type_id', 'year', 'type', 'days', 'period', 'application_id', 'note', 'created_by'])]
class LeaveTransaction extends Model
{
    protected $table = 'hrms_leave_transactions';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['days' => 'decimal:1'];
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }
}
