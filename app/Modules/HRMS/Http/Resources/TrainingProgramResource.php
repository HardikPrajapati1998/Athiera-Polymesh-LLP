<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrainingProgramResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'company_id' => $this->company_id, 'company' => $this->whenLoaded('company', fn (): array => $this->company->only(['id', 'name', 'code'])),
            'category_id' => $this->category_id, 'category' => $this->whenLoaded('category', fn (): ?array => $this->category?->only(['id', 'name', 'code'])),
            'trainer_id' => $this->trainer_id, 'trainer' => $this->whenLoaded('trainer', fn (): ?array => $this->trainer?->only(['id', 'name', 'is_external'])),
            'title' => $this->title, 'description' => $this->description, 'mode' => $this->mode, 'location' => $this->location,
            'start_date' => $this->start_date?->toDateString(), 'end_date' => $this->end_date?->toDateString(),
            'capacity' => $this->capacity, 'enrolled_count' => $this->enrolled_count ?? null,
            'seats_left' => $this->capacity !== null && isset($this->enrolled_count) ? max($this->capacity - $this->enrolled_count, 0) : null,
            'is_mandatory' => $this->is_mandatory, 'issues_certificate' => $this->issues_certificate, 'status' => $this->status,
        ];
    }
}
