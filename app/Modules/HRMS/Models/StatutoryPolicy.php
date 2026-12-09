<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['company_id', 'type', 'effective_from', 'config', 'note', 'is_active'])]
class StatutoryPolicy extends Model
{
    use TracksActors;

    protected $table = 'hrms_statutory_policies';

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'config' => 'array', 'is_active' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
