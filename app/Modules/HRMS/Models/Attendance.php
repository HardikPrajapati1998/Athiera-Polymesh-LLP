<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'attendance_date', 'shift_id', 'check_in_at', 'check_out_at', 'status', 'late_minutes', 'early_minutes', 'worked_minutes', 'overtime_minutes', 'source', 'approval_status', 'approved_by', 'approved_at', 'remarks'])]
class Attendance extends Model
{
    use TracksActors;

    protected $table = 'hrms_attendance';

    protected function casts(): array
    {
        return ['attendance_date' => 'date', 'check_in_at' => 'datetime', 'check_out_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
