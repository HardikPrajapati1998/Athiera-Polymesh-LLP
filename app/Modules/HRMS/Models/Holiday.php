<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['company_id', 'branch_id', 'name', 'holiday_date', 'type', 'description', 'is_active'])]
class Holiday extends Model
{
    use SoftDeletes, TracksActors;

    protected $table = 'hrms_holidays';

    protected function casts(): array
    {
        return ['holiday_date' => 'date', 'is_active' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
