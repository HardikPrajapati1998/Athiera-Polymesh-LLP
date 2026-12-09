<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['requisition_id', 'company_id', 'title', 'description', 'location', 'channel', 'status', 'posted_at', 'closes_at'])]
class JobPosting extends Model
{
    use SoftDeletes, TracksActors;

    protected $table = 'hrms_job_postings';

    protected function casts(): array
    {
        return ['posted_at' => 'datetime', 'closes_at' => 'date'];
    }

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(JobRequisition::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
