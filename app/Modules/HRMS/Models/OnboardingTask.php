<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['onboarding_id', 'task_key', 'title', 'description', 'is_required', 'status', 'notes', 'completed_by', 'completed_at', 'sort_order'])]
class OnboardingTask extends Model
{
    protected $table = 'hrms_onboarding_tasks';

    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'completed_at' => 'datetime'];
    }

    public function onboarding(): BelongsTo
    {
        return $this->belongsTo(Onboarding::class);
    }
}
