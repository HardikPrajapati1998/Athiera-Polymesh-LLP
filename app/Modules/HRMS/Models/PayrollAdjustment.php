<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'period', 'type', 'amount', 'description', 'payroll_item_id'])]
class PayrollAdjustment extends Model
{
    use TracksActors;

    protected $table = 'hrms_payroll_adjustments';

    protected function casts(): array
    {
        return ['period' => 'date', 'amount' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
