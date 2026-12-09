<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InterviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'candidate_id' => $this->candidate_id,
            'candidate' => $this->whenLoaded('candidate', fn (): array => $this->candidate->only(['id', 'candidate_code', 'status']) + ['full_name' => $this->candidate->full_name]),
            'round' => $this->round,
            'round_name' => $this->round_name,
            'mode' => $this->mode,
            'scheduled_at' => $this->scheduled_at,
            'duration_minutes' => $this->duration_minutes,
            'location' => $this->location,
            'interviewer_id' => $this->interviewer_id,
            'interviewer' => $this->whenLoaded('interviewer', fn (): ?array => $this->interviewer ? $this->interviewer->only(['id', 'employee_code']) + ['full_name' => $this->interviewer->full_name] : null),
            'status' => $this->status,
            'rating' => $this->rating,
            'recommendation' => $this->recommendation,
            'feedback' => $this->feedback,
            'completed_at' => $this->completed_at,
        ];
    }
}
