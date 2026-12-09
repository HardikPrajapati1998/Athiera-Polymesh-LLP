<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['payroll_item_id', 'employee_id', 'period', 'number', 'generated_at'])]
class Payslip extends Model
{
    protected $table = 'hrms_payslips';

    protected function casts(): array
    {
        return ['period' => 'date', 'generated_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PayrollItem::class, 'payroll_item_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
