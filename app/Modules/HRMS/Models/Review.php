<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['cycle_id', 'employee_id', 'manager_id', 'status', 'self_rating', 'manager_rating', 'final_rating', 'self_comment', 'manager_comment', 'decision_note', 'self_submitted_at', 'manager_submitted_at', 'completed_at', 'completed_by'])]
class Review extends Model
{
    use TracksActors;

    protected $table = 'hrms_reviews';

    protected function casts(): array
    {
        return ['self_rating' => 'float', 'manager_rating' => 'float', 'final_rating' => 'float', 'self_submitted_at' => 'datetime', 'manager_submitted_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ReviewCycle::class, 'cycle_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReviewItem::class, 'review_id');
    }
}
