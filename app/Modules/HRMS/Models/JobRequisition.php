<?php

namespace App\Modules\HRMS\Models;

use App\Models\User;
use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['requisition_code', 'company_id', 'branch_id', 'department_id', 'designation_id', 'title', 'vacancies', 'employment_type', 'min_experience_years', 'description', 'requirements', 'closing_date', 'status', 'requested_by', 'approved_by', 'approved_at', 'decision_note'])]
class JobRequisition extends Model
{
    use SoftDeletes, TracksActors;

    protected $table = 'hrms_job_requisitions';

    protected function casts(): array
    {
        return ['closing_date' => 'date', 'approved_at' => 'datetime', 'vacancies' => 'integer', 'min_experience_years' => 'decimal:1'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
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

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class, 'requisition_id');
    }

    public function postings(): HasMany
    {
        return $this->hasMany(JobPosting::class, 'requisition_id');
    }
}
