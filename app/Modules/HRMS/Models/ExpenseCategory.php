<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['company_id', 'name', 'code', 'max_amount', 'requires_receipt', 'is_active'])]
class ExpenseCategory extends Model
{
    use SoftDeletes;
    use TracksActors;

    protected $table = 'hrms_expense_categories';

    protected function casts(): array
    {
        return ['max_amount' => 'decimal:2', 'requires_receipt' => 'boolean', 'is_active' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
