<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['company_id', 'name', 'code', 'start_time', 'end_time', 'grace_minutes', 'break_minutes', 'full_day_minutes', 'half_day_minutes', 'overtime_after_minutes', 'weekly_offs', 'is_default', 'is_active'])]
class Shift extends Model
{
    use SoftDeletes, TracksActors;

    protected $table = 'hrms_shifts';

    protected function casts(): array
    {
        return ['weekly_offs' => 'array', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
