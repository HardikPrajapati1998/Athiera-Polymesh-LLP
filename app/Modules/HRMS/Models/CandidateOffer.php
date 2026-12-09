<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['candidate_id', 'branch_id', 'department_id', 'designation_id', 'grade_id', 'employment_type', 'joining_date', 'offered_ctc', 'expires_on', 'status', 'notes', 'approved_by', 'approved_at', 'sent_at', 'responded_at'])]
class CandidateOffer extends Model
{
    use TracksActors;

    protected $table = 'hrms_candidate_offers';

    protected function casts(): array
    {
        return ['joining_date' => 'date', 'expires_on' => 'date', 'offered_ctc' => 'decimal:2', 'approved_at' => 'datetime', 'sent_at' => 'datetime', 'responded_at' => 'datetime'];
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }
}
