<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['attendance_id', 'employee_id', 'attendance_date', 'action', 'old_values', 'new_values', 'note', 'actor_id'])]
class AttendanceLog extends Model
{
    protected $table = 'hrms_attendance_logs';

    protected function casts(): array
    {
        return ['attendance_date' => 'date', 'old_values' => 'array', 'new_values' => 'array'];
    }

    public $timestamps = false;

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
