<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['company_id', 'category_id', 'trainer_id', 'title', 'description', 'mode', 'location', 'start_date', 'end_date', 'capacity', 'is_mandatory', 'issues_certificate', 'status'])]
class TrainingProgram extends Model
{
    use SoftDeletes;
    use TracksActors;

    protected $table = 'hrms_training_programs';

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'is_mandatory' => 'boolean', 'issues_certificate' => 'boolean', 'capacity' => 'integer'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TrainingCategory::class, 'category_id');
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(Trainer::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(TrainingEnrollment::class, 'program_id');
    }
}
