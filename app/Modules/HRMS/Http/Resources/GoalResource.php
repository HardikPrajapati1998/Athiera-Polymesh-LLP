<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GoalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'employee_id' => $this->employee_id, 'employee' => $this->whenLoaded('employee', fn (): array => [...$this->employee->only(['id', 'employee_code']), 'full_name' => $this->employee->full_name, 'department' => $this->employee->relationLoaded('department') ? $this->employee->department?->name : null]),
            'cycle' => $this->whenLoaded('cycle', fn (): ?array => $this->cycle?->only(['id', 'name'])), 'kpi' => $this->whenLoaded('kpi', fn (): ?array => $this->kpi?->only(['id', 'name', 'code'])),
            'title' => $this->title, 'description' => $this->description, 'target' => $this->target, 'weight' => $this->weight, 'due_date' => $this->due_date->toDateString(), 'progress' => $this->progress, 'status' => $this->status,
        ];
    }
}
