<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['program_id', 'employee_id', 'status', 'nominated_by', 'score', 'remarks', 'completed_at'])]
class TrainingEnrollment extends Model
{
    protected $table = 'hrms_training_enrollments';

    protected function casts(): array
    {
        return ['score' => 'float', 'completed_at' => 'datetime'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(TrainingProgram::class, 'program_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(TrainingAttendance::class, 'enrollment_id');
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(TrainingFeedback::class, 'enrollment_id');
    }

    public function certificate(): HasOne
    {
        return $this->hasOne(TrainingCertificate::class, 'enrollment_id');
    }
}
