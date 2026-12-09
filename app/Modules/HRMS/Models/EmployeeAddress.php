<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'type', 'line', 'city', 'state', 'country', 'postal_code'])]
class EmployeeAddress extends Model
{
    protected $table = 'hrms_employee_addresses';

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
