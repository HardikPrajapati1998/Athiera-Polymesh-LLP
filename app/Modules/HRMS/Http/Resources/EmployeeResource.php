<?php

namespace App\Modules\HRMS\Http\Resources;

use App\Modules\HRMS\Support\Masker;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class EmployeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $gate = $request->user() ? Gate::forUser($request->user()) : null;
        $detailed = $this->relationLoaded('addresses');
        $person = fn ($employee): ?array => $employee ? ['id' => $employee->id, 'employee_code' => $employee->employee_code, 'name' => $employee->full_name] : null;

        $data = [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'full_name' => $this->full_name,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'mobile' => $this->mobile,
            'photo_url' => $this->photo_path ? route('api.v1.hrms.employees.photo', $this->resource) : null,
            'company_id' => $this->company_id,
            'branch_id' => $this->branch_id,
            'department_id' => $this->department_id,
            'designation_id' => $this->designation_id,
            'grade_id' => $this->grade_id,
            'reporting_manager_id' => $this->reporting_manager_id,
            'secondary_manager_id' => $this->secondary_manager_id,
            'company' => $this->whenLoaded('company'),
            'branch' => $this->whenLoaded('branch'),
            'department' => $this->whenLoaded('department'),
            'designation' => $this->whenLoaded('designation'),
            'grade' => $this->whenLoaded('grade'),
            'reporting_manager' => $this->whenLoaded('reportingManager', fn (): ?array => $person($this->reportingManager)),
            'employment_type' => $this->employment_type,
            'joining_date' => $this->joining_date?->toDateString(),
            'status' => $this->status,
            'has_login' => $this->user_id !== null,
            'created_at' => $this->created_at,
        ];

        if (! $detailed) {
            return $data;
        }

        $canIdentity = $gate?->allows('viewIdentity', $this->resource) ?? false;
        $canBank = $gate?->allows('viewBank', $this->resource) ?? false;
        $canCompensation = $gate?->allows('viewCompensation', $this->resource) ?? false;
        $address = fn (string $type): ?array => $this->addresses->firstWhere('type', $type)?->only(['line', 'city', 'state', 'country', 'postal_code']);

        return $data + [
            'gender' => $this->gender,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'marital_status' => $this->marital_status,
            'blood_group' => $this->blood_group,
            'personal_email' => $this->personal_email,
            'probation_months' => $this->probation_months,
            'confirmation_date' => $this->confirmation_date?->toDateString(),
            'work_location' => $this->work_location,
            'shift_id' => $this->shift_id,
            'secondary_manager' => $this->whenLoaded('secondaryManager', fn (): ?array => $person($this->secondaryManager)),
            'direct_reports_count' => $this->whenCounted('directReports'),
            'addresses' => ['current' => $address('current'), 'permanent' => $address('permanent')],
            'identity' => [
                'restricted' => ! $canIdentity,
                'pan_number' => $canIdentity ? $this->pan_number : Masker::mask($this->pan_number),
                'aadhaar_number' => $canIdentity ? $this->aadhaar_number : Masker::mask($this->aadhaar_number),
                'passport_number' => $canIdentity ? $this->passport_number : Masker::mask($this->passport_number),
                'other_id_type' => $this->other_id_type,
                'other_id_number' => $canIdentity ? $this->other_id_number : Masker::mask($this->other_id_number),
            ],
            'bank' => $canBank ? $this->bankDetail?->only(['bank_name', 'account_holder_name', 'account_number', 'ifsc_code', 'branch_name']) : null,
            'bank_restricted' => ! $canBank,
            'emergency_contacts' => $this->emergencyContacts->map->only(['name', 'relationship', 'mobile', 'address'])->values(),
            'education' => $this->education->map->only(['qualification', 'institution', 'passing_year', 'grade'])->values(),
            'experiences' => $this->experiences->map(fn ($row): array => $row->only(['previous_company', 'previous_designation', 'from_date', 'to_date']) + ($canCompensation ? ['previous_salary' => $row->previous_salary] : []))->values(),
            'login' => $this->whenLoaded('user', fn (): ?array => $this->user ? ['email' => $this->user->email, 'is_active' => $this->user->is_active] : null),
            'abilities' => [
                'update' => $gate?->allows('update', $this->resource) ?? false,
                'delete' => $gate?->allows('delete', $this->resource) ?? false,
                'view_documents' => $gate?->allows('viewDocuments', $this->resource) ?? false,
                'download_documents' => $gate?->allows('downloadDocuments', $this->resource) ?? false,
                'manage_documents' => $gate?->allows('manageDocuments', $this->resource) ?? false,
                'create_login' => $gate?->allows('createLogin', $this->resource) ?? false,
                'view_history' => $gate?->allows('update', $this->resource) ?? false,
            ],
        ];
    }
}
