<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'from_shift_id', 'to_shift_id', 'effective_from', 'effective_to', 'reason', 'status', 'decided_by', 'decided_at', 'decision_note'])]
class ShiftChangeRequest extends Model
{
    use TracksActors;

    protected $table = 'hrms_shift_change_requests';

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'effective_to' => 'date', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function fromShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'from_shift_id');
    }

    public function toShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'to_shift_id');
    }
}
