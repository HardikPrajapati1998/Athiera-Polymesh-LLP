<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['claim_number', 'employee_id', 'category_id', 'expense_date', 'amount', 'description', 'status', 'levels', 'current_level', 'submitted_at'])]
class Expense extends Model
{
    use TracksActors;

    protected $table = 'hrms_expenses';

    protected function casts(): array
    {
        return ['expense_date' => 'date', 'amount' => 'decimal:2', 'levels' => 'array', 'submitted_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(ExpenseReceipt::class, 'expense_id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(ExpenseApproval::class, 'expense_id');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(ExpensePayment::class, 'expense_id');
    }
}
