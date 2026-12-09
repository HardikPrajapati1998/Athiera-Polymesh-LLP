<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'name', 'relationship', 'mobile', 'address'])]
class EmployeeEmergencyContact extends Model
{
    protected $table = 'hrms_employee_emergency_contacts';

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
