<?php

namespace App\Modules\HRMS\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'given_by', 'cycle_id', 'type', 'message'])]
class Feedback extends Model
{
    protected $table = 'hrms_feedback';

    protected function casts(): array
    {
        return [];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'given_by');
    }
}
