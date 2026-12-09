<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['company_id', 'rating_scale_id', 'name', 'period_start', 'period_end', 'self_due', 'manager_due', 'approval_flow', 'status'])]
class ReviewCycle extends Model
{
    use SoftDeletes;
    use TracksActors;

    protected $table = 'hrms_review_cycles';

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'self_due' => 'date', 'manager_due' => 'date'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function ratingScale(): BelongsTo
    {
        return $this->belongsTo(RatingScale::class, 'rating_scale_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'cycle_id');
    }
}
