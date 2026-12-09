<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['employee_id', 'leave_type_id', 'from_date', 'to_date', 'half_day_session', 'days', 'reason', 'status', 'levels', 'current_level'])]
class LeaveApplication extends Model
{
    use TracksActors;

    protected $table = 'hrms_leave_applications';

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date', 'days' => 'decimal:1', 'levels' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(LeaveAttachment::class, 'application_id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(LeaveApproval::class, 'application_id')->orderBy('id');
    }
}
