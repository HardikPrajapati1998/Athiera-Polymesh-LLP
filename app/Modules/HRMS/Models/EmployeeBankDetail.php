<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'bank_name', 'account_holder_name', 'account_number', 'ifsc_code', 'branch_name'])]
class EmployeeBankDetail extends Model
{
    protected $table = 'hrms_employee_bank_details';

    protected function casts(): array
    {
        return ['account_number' => 'encrypted'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
