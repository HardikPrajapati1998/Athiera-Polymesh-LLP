<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeedbackResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'employee_id' => $this->employee_id, 'employee' => $this->whenLoaded('employee', fn (): array => [...$this->employee->only(['id', 'employee_code']), 'full_name' => $this->employee->full_name, 'department' => $this->employee->relationLoaded('department') ? $this->employee->department?->name : null]),
            'type' => $this->type, 'message' => $this->message, 'given_by' => $this->whenLoaded('giver', fn (): ?string => $this->giver?->name), 'created_at' => $this->created_at,
        ];
    }
}
