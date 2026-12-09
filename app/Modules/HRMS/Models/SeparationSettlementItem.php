<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['separation_id', 'kind', 'label', 'amount', 'source'])]
class SeparationSettlementItem extends Model
{
    protected $table = 'hrms_separation_settlement_items';

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
