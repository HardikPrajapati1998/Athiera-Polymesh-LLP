<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CandidateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'candidate_code' => $this->candidate_code,
            'requisition_id' => $this->requisition_id,
            'requisition' => $this->whenLoaded('requisition', fn (): array => $this->requisition->only(['id', 'requisition_code', 'title', 'vacancies', 'status']) + ['department' => $this->requisition->department?->name]),
            'company_id' => $this->company_id,
            'posting_id' => $this->posting_id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'mobile' => $this->mobile,
            'source' => $this->source,
            'current_company' => $this->current_company,
            'current_designation' => $this->current_designation,
            'total_experience_years' => $this->total_experience_years,
            'notes' => $this->notes,
            'status' => $this->status,
            'rejection_reason' => $this->rejection_reason,
            'has_resume' => $this->resume_document_id !== null,
            'resume_name' => $this->whenLoaded('resume', fn (): ?string => $this->resume?->original_name),
            'employee_id' => $this->employee_id,
            'employee' => $this->whenLoaded('employee', fn (): ?array => $this->employee ? $this->employee->only(['id', 'employee_code']) + ['full_name' => $this->employee->full_name] : null),
            'interviews' => InterviewResource::collection($this->whenLoaded('interviews')),
            'offers' => OfferResource::collection($this->whenLoaded('offers')),
            'created_at' => $this->created_at,
        ];
    }
}
