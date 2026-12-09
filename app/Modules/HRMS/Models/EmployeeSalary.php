<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['employee_id', 'effective_from', 'reason', 'monthly_gross'])]
class EmployeeSalary extends Model
{
    use TracksActors;

    protected $table = 'hrms_employee_salaries';

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'monthly_gross' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(EmployeeSalaryItem::class, 'salary_id');
    }
}
