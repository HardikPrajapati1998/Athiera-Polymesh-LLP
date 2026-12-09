<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ImprovementPlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'employee_id' => $this->employee_id, 'employee' => $this->whenLoaded('employee', fn (): array => [...$this->employee->only(['id', 'employee_code']), 'full_name' => $this->employee->full_name, 'department' => $this->employee->relationLoaded('department') ? $this->employee->department?->name : null]),
            'title' => $this->title, 'reason' => $this->reason, 'actions' => $this->actions, 'start_date' => $this->start_date->toDateString(), 'end_date' => $this->end_date->toDateString(), 'status' => $this->status, 'outcome' => $this->outcome,
        ];
    }
}
