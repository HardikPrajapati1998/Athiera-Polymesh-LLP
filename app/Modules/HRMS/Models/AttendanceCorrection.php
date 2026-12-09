<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'attendance_id', 'attendance_date', 'requested_check_in', 'requested_check_out', 'reason', 'status', 'decided_by', 'decided_at', 'decision_note'])]
class AttendanceCorrection extends Model
{
    use TracksActors;

    protected $table = 'hrms_attendance_corrections';

    protected function casts(): array
    {
        return ['attendance_date' => 'date', 'requested_check_in' => 'datetime', 'requested_check_out' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }
}
