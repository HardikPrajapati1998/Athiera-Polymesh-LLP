<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['run_id', 'employee_id', 'period', 'calendar_days', 'payable_days', 'lop_days', 'overtime_minutes', 'gross', 'total_deductions', 'net', 'employer_contribution', 'manual_adjustment', 'adjustment_reason', 'earnings', 'deductions', 'employer', 'warnings', 'snapshot'])]
class PayrollItem extends Model
{
    protected $table = 'hrms_payroll_items';

    protected function casts(): array
    {
        return ['period' => 'date', 'payable_days' => 'float', 'lop_days' => 'float', 'gross' => 'float', 'total_deductions' => 'float', 'net' => 'float', 'employer_contribution' => 'float', 'manual_adjustment' => 'float', 'earnings' => 'array', 'deductions' => 'array', 'employer' => 'array', 'warnings' => 'array', 'snapshot' => 'array'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
