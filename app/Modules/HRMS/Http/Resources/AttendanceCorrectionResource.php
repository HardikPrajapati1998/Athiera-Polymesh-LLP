<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceCorrectionResource extends JsonResource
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
            'requested_check_in' => $this->requested_check_in, 'requested_check_out' => $this->requested_check_out,
            'reason' => $this->reason, 'status' => $this->status, 'decided_at' => $this->decided_at, 'decision_note' => $this->decision_note, 'created_at' => $this->created_at,
        ];
    }
}
