<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['separation_id', 'department', 'status', 'note', 'cleared_by', 'cleared_at'])]
class SeparationClearance extends Model
{
    protected $table = 'hrms_separation_clearances';

    protected function casts(): array
    {
        return ['cleared_at' => 'datetime'];
    }
}
