<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['salary_id', 'component_id', 'amount'])]
class EmployeeSalaryItem extends Model
{
    public $timestamps = false;

    protected $table = 'hrms_employee_salary_items';

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(SalaryComponent::class);
    }
}
