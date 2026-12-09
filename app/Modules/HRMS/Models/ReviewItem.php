<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['review_id', 'goal_id', 'kpi_id', 'title', 'weight', 'self_rating', 'self_comment', 'manager_rating', 'manager_comment'])]
class ReviewItem extends Model
{
    protected $table = 'hrms_review_items';

    protected function casts(): array
    {
        return ['weight' => 'float'];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class, 'review_id');
    }
}
