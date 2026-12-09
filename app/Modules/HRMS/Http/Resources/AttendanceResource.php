<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'employee_id' => $this->employee_id,
            'employee' => $this->whenLoaded('employee', fn (): array => $this->employee->only(['id', 'employee_code']) + ['full_name' => $this->employee->full_name, 'department' => $this->employee->department?->name]),
            'attendance_date' => $this->attendance_date->toDateString(),
            'shift' => $this->whenLoaded('shift', fn (): ?array => $this->shift?->only(['id', 'name', 'code'])),
            'check_in_at' => $this->check_in_at, 'check_out_at' => $this->check_out_at, 'status' => $this->status,
            'late_minutes' => $this->late_minutes, 'early_minutes' => $this->early_minutes, 'worked_minutes' => $this->worked_minutes, 'overtime_minutes' => $this->overtime_minutes,
            'source' => $this->source, 'approval_status' => $this->approval_status, 'remarks' => $this->remarks,
        ];
    }
}
