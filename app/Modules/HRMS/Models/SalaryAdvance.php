<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'amount', 'monthly_installment', 'recovered', 'recovery_from', 'reason', 'status'])]
class SalaryAdvance extends Model
{
    use TracksActors;

    protected $table = 'hrms_salary_advances';

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'monthly_installment' => 'decimal:2', 'recovered' => 'decimal:2', 'recovery_from' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function getBalanceAttribute(): float
    {
        return round((float) $this->amount - (float) $this->recovered, 2);
    }
}
