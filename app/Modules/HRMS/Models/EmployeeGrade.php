<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'code', 'level', 'description', 'is_active'])]
class EmployeeGrade extends Model
{
    use SoftDeletes, TracksActors;

    protected $table = 'hrms_employee_grades';

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'level' => 'integer'];
    }
}
