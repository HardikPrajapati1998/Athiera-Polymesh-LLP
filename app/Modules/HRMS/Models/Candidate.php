<?php

namespace App\Modules\HRMS\Models;

use App\Models\Document;
use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['candidate_code', 'requisition_id', 'company_id', 'posting_id', 'first_name', 'last_name', 'email', 'mobile', 'source', 'current_company', 'current_designation', 'total_experience_years', 'notes', 'resume_document_id', 'status', 'rejection_reason', 'employee_id'])]
class Candidate extends Model
{
    use SoftDeletes, TracksActors;

    protected $table = 'hrms_candidates';

    protected function casts(): array
    {
        return ['total_experience_years' => 'decimal:1'];
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(JobRequisition::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function resume(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'resume_document_id');
    }

    public function interviews(): HasMany
    {
        return $this->hasMany(CandidateInterview::class)->orderBy('round')->orderBy('scheduled_at');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(CandidateOffer::class)->latest('id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(CandidateStatusHistory::class)->latest('id');
    }
}
