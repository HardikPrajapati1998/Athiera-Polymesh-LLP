<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'previous_company', 'previous_designation', 'from_date', 'to_date', 'previous_salary'])]
class EmployeeExperience extends Model
{
    protected $table = 'hrms_employee_experiences';

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date', 'previous_salary' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
