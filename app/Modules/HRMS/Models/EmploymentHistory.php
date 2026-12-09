<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'change_type', 'effective_date', 'old_values', 'new_values', 'reason', 'created_by'])]
class EmploymentHistory extends Model
{
    protected $table = 'hrms_employment_history';

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'old_values' => 'array', 'new_values' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
