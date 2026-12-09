<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeShiftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'employee_id' => $this->employee_id, 'employee' => $this->whenLoaded('employee', fn (): array => $this->employee->only(['id', 'employee_code']) + ['full_name' => $this->employee->full_name, 'department' => $this->employee->department?->name]),
            'shift_id' => $this->shift_id, 'shift' => $this->whenLoaded('shift', fn (): ?array => $this->shift ? [...$this->shift->only(['id', 'name', 'code']), 'start_time' => substr($this->shift->start_time, 0, 5), 'end_time' => substr($this->shift->end_time, 0, 5)] : null),
            'effective_from' => $this->effective_from->toDateString(), 'effective_to' => $this->effective_to?->toDateString(), 'source' => $this->source,
        ];
    }
}
