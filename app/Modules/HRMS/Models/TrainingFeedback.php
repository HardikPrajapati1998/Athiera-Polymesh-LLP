<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['enrollment_id', 'rating', 'comments'])]
class TrainingFeedback extends Model
{
    protected $table = 'hrms_training_feedback';

    protected function casts(): array
    {
        return ['rating' => 'integer'];
    }
}
