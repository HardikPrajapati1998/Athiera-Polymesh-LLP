<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftChangeRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'employee_id' => $this->employee_id, 'employee' => $this->whenLoaded('employee', fn (): array => $this->employee->only(['id', 'employee_code']) + ['full_name' => $this->employee->full_name, 'department' => $this->employee->department?->name]),
            'from_shift' => $this->whenLoaded('fromShift', fn (): ?array => $this->fromShift?->only(['id', 'name', 'code'])),
            'to_shift' => $this->whenLoaded('toShift', fn (): ?array => $this->toShift?->only(['id', 'name', 'code'])),
            'effective_from' => $this->effective_from->toDateString(), 'effective_to' => $this->effective_to?->toDateString(),
            'reason' => $this->reason, 'status' => $this->status, 'decision_note' => $this->decision_note, 'created_at' => $this->created_at,
        ];
    }
}
