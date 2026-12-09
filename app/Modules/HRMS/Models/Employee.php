<?php

namespace App\Modules\HRMS\Models;

use App\Models\User;
use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'employee_code', 'user_id', 'company_id', 'branch_id', 'department_id', 'designation_id', 'grade_id', 'shift_id',
    'reporting_manager_id', 'secondary_manager_id', 'first_name', 'middle_name', 'last_name', 'gender',
    'date_of_birth', 'marital_status', 'blood_group', 'photo_path', 'email', 'personal_email', 'mobile',
    'employment_type', 'joining_date', 'probation_months', 'confirmation_date', 'work_location', 'status',
    'pan_number', 'pan_hash', 'aadhaar_number', 'aadhaar_hash', 'passport_number', 'other_id_type', 'other_id_number',
])]
class Employee extends Model
{
    use SoftDeletes, TracksActors;

    protected $table = 'hrms_employees';

    /** Fields that must never appear in audit trails or logs. */
    public const SENSITIVE = ['pan_number', 'pan_hash', 'aadhaar_number', 'aadhaar_hash', 'passport_number', 'other_id_number'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'joining_date' => 'date',
            'confirmation_date' => 'date',
            'probation_months' => 'integer',
            'pan_number' => 'encrypted',
            'aadhaar_number' => 'encrypted',
            'passport_number' => 'encrypted',
            'other_id_number' => 'encrypted',
        ];
    }

    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name])));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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

    public function grade(): BelongsTo
    {
        return $this->belongsTo(EmployeeGrade::class, 'grade_id');
    }

    public function reportingManager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reporting_manager_id');
    }

    public function secondaryManager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'secondary_manager_id');
    }

    public function directReports(): HasMany
    {
        return $this->hasMany(self::class, 'reporting_manager_id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(EmployeeAddress::class);
    }

    public function bankDetail(): HasOne
    {
        return $this->hasOne(EmployeeBankDetail::class);
    }

    public function emergencyContacts(): HasMany
    {
        return $this->hasMany(EmployeeEmergencyContact::class);
    }

    public function education(): HasMany
    {
        return $this->hasMany(EmployeeEducation::class);
    }

    public function experiences(): HasMany
    {
        return $this->hasMany(EmployeeExperience::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(EmploymentHistory::class)->orderByDesc('effective_date')->orderByDesc('id');
    }
}
