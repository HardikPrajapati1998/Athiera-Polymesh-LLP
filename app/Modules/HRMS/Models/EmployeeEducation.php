<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'qualification', 'institution', 'passing_year', 'grade'])]
class EmployeeEducation extends Model
{
    protected $table = 'hrms_employee_education';

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
