<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['employee_id', 'type', 'reason', 'requested_by', 'submitted_on', 'notice_days', 'requested_last_day', 'approved_last_day', 'status', 'decided_by', 'decided_at', 'decision_note', 'previous_status', 'exit_interview_on', 'exit_interview', 'settlement_status', 'settlement_net', 'settlement_approved_by', 'settlement_approved_at', 'relieving_letter_no', 'experience_letter_no', 'completed_at', 'completed_by'])]
class Separation extends Model
{
    protected $table = 'hrms_separations';

    protected function casts(): array
    {
        return ['submitted_on' => 'date', 'requested_last_day' => 'date', 'approved_last_day' => 'date', 'decided_at' => 'datetime', 'exit_interview_on' => 'date', 'exit_interview' => 'array', 'settlement_net' => 'decimal:2', 'settlement_approved_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function clearances(): HasMany
    {
        return $this->hasMany(SeparationClearance::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(SeparationAsset::class);
    }

    public function settlementItems(): HasMany
    {
        return $this->hasMany(SeparationSettlementItem::class);
    }
}
