<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrainingEnrollmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'program_id' => $this->program_id,
            'program' => $this->whenLoaded('program', fn (): array => [...$this->program->only(['id', 'title', 'mode', 'location', 'status', 'issues_certificate']), 'start_date' => $this->program->start_date?->toDateString(), 'end_date' => $this->program->end_date?->toDateString()]),
            'employee_id' => $this->employee_id,
            'employee' => $this->whenLoaded('employee', fn (): array => [...$this->employee->only(['id', 'employee_code']), 'full_name' => $this->employee->full_name, 'department' => $this->employee->relationLoaded('department') ? $this->employee->department?->name : null]),
            'status' => $this->status, 'score' => $this->score, 'remarks' => $this->remarks, 'completed_at' => $this->completed_at?->toIso8601String(),
            'attended_days' => $this->attended_days ?? null,
            'feedback' => $this->whenLoaded('feedback', fn (): ?array => $this->feedback?->only(['rating', 'comments'])),
            'certificate' => $this->whenLoaded('certificate', fn (): ?array => $this->certificate === null ? null : ['number' => $this->certificate->number, 'issued_on' => $this->certificate->issued_on->toDateString()]),
        ];
    }
}
