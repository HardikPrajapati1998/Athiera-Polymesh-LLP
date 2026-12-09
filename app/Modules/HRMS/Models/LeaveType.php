<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['company_id', 'policy_id', 'name', 'code', 'is_paid', 'days_per_year', 'accrual_type', 'max_carry_forward', 'max_consecutive_days', 'min_notice_days', 'allow_half_day', 'count_off_days', 'gender_restriction', 'is_active'])]
class LeaveType extends Model
{
    use SoftDeletes, TracksActors;

    protected $table = 'hrms_leave_types';

    protected function casts(): array
    {
        return ['is_paid' => 'boolean', 'allow_half_day' => 'boolean', 'count_off_days' => 'boolean', 'is_active' => 'boolean', 'days_per_year' => 'decimal:1', 'max_carry_forward' => 'decimal:1'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(LeavePolicy::class);
    }
}
