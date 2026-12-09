<?php

namespace App\Modules\HRMS\Models;

use App\Models\Document;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['expense_id', 'document_id'])]
class ExpenseReceipt extends Model
{
    protected $table = 'hrms_expense_receipts';

    protected function casts(): array
    {
        return [];
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'expense_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }
}
