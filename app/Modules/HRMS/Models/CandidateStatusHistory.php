<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['candidate_id', 'from_status', 'to_status', 'note', 'changed_by'])]
class CandidateStatusHistory extends Model
{
    protected $table = 'hrms_candidate_status_history';

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }
}
