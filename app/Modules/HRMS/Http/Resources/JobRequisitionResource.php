<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobRequisitionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'requisition_code' => $this->requisition_code,
            'company_id' => $this->company_id,
            'company' => $this->whenLoaded('company', fn (): array => $this->company->only(['id', 'name', 'code'])),
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn (): ?array => $this->branch?->only(['id', 'name', 'code'])),
            'department_id' => $this->department_id,
            'department' => $this->whenLoaded('department', fn (): array => $this->department->only(['id', 'name', 'code'])),
            'designation_id' => $this->designation_id,
            'designation' => $this->whenLoaded('designation', fn (): array => $this->designation->only(['id', 'name'])),
            'title' => $this->title,
            'vacancies' => $this->vacancies,
            'candidates_count' => $this->whenCounted('candidates'),
            'filled' => $this->hired_count ?? null,
            'employment_type' => $this->employment_type,
            'min_experience_years' => $this->min_experience_years,
            'description' => $this->description,
            'requirements' => $this->requirements,
            'closing_date' => $this->closing_date?->toDateString(),
            'status' => $this->status,
            'requested_by' => $this->requested_by,
            'approved_at' => $this->approved_at,
            'decision_note' => $this->decision_note,
            'created_at' => $this->created_at,
        ];
    }
}
