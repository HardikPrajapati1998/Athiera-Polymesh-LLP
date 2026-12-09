<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OfferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canSeeSalary = $request->user()?->hasPermissionTo('hrms.salary.view') ?? false;

        return [
            'id' => $this->id,
            'candidate_id' => $this->candidate_id,
            'candidate' => $this->whenLoaded('candidate', fn (): array => $this->candidate->only(['id', 'candidate_code']) + ['full_name' => $this->candidate->full_name]),
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn (): array => $this->branch->only(['id', 'name'])),
            'department_id' => $this->department_id,
            'department' => $this->whenLoaded('department', fn (): array => $this->department->only(['id', 'name'])),
            'designation_id' => $this->designation_id,
            'designation' => $this->whenLoaded('designation', fn (): array => $this->designation->only(['id', 'name'])),
            'grade_id' => $this->grade_id,
            'employment_type' => $this->employment_type,
            'joining_date' => $this->joining_date?->toDateString(),
            'offered_ctc' => $canSeeSalary ? $this->offered_ctc : null,
            'ctc_hidden' => ! $canSeeSalary,
            'expires_on' => $this->expires_on?->toDateString(),
            'status' => $this->status,
            'notes' => $this->notes,
            'approved_at' => $this->approved_at,
            'sent_at' => $this->sent_at,
            'responded_at' => $this->responded_at,
            'created_at' => $this->created_at,
        ];
    }
}
