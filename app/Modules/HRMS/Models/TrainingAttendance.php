<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['enrollment_id', 'session_date', 'present', 'marked_by'])]
class TrainingAttendance extends Model
{
    protected $table = 'hrms_training_attendance';

    protected function casts(): array
    {
        return ['session_date' => 'date', 'present' => 'boolean'];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(TrainingEnrollment::class, 'enrollment_id');
    }
}
