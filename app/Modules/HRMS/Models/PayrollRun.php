<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['company_id', 'period', 'status', 'employee_count', 'total_gross', 'total_deductions', 'total_net', 'total_employer_cost', 'validation', 'calculated_by', 'calculated_at', 'reviewed_by', 'reviewed_at', 'approved_by', 'approved_at', 'processed_by', 'processed_at', 'locked_by', 'locked_at', 'note'])]
class PayrollRun extends Model
{
    use TracksActors;

    protected $table = 'hrms_payroll_runs';

    protected function casts(): array
    {
        return ['period' => 'date', 'validation' => 'array', 'total_gross' => 'decimal:2', 'total_deductions' => 'decimal:2', 'total_net' => 'decimal:2', 'total_employer_cost' => 'decimal:2', 'calculated_at' => 'datetime', 'reviewed_at' => 'datetime', 'approved_at' => 'datetime', 'processed_at' => 'datetime', 'locked_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class, 'run_id');
    }
}
