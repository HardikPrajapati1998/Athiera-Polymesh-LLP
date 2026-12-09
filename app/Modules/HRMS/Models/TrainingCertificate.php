<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['enrollment_id', 'number', 'issued_on', 'issued_by'])]
class TrainingCertificate extends Model
{
    protected $table = 'hrms_training_certificates';

    protected function casts(): array
    {
        return ['issued_on' => 'date'];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(TrainingEnrollment::class, 'enrollment_id');
    }
}
