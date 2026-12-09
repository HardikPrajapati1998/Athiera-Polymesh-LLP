<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['company_id', 'name', 'min_value', 'max_value', 'labels', 'is_default', 'is_active'])]
class RatingScale extends Model
{
    use SoftDeletes;
    use TracksActors;

    protected $table = 'hrms_rating_scales';

    protected function casts(): array
    {
        return ['labels' => 'array', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
