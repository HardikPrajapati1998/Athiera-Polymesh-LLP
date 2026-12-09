<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'roster_date', 'shift_id', 'is_off', 'status', 'approved_by', 'approved_at', 'note'])]
class Roster extends Model
{
    use TracksActors;

    protected $table = 'hrms_rosters';

    protected function casts(): array
    {
        return ['roster_date' => 'date', 'is_off' => 'boolean', 'approved_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
