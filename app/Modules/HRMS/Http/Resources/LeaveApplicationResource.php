<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeaveApplicationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $pending = $this->status === 'pending' ? ($this->levels[$this->current_level] ?? null) : null;

        return [
            'id' => $this->id, 'employee_id' => $this->employee_id,
            'employee' => $this->whenLoaded('employee', fn (): array => $this->employee->only(['id', 'employee_code']) + ['full_name' => $this->employee->full_name]),
            'leave_type' => $this->whenLoaded('leaveType', fn (): array => $this->leaveType->only(['id', 'name', 'code', 'is_paid'])),
            'from_date' => $this->from_date->toDateString(), 'to_date' => $this->to_date->toDateString(), 'half_day_session' => $this->half_day_session,
            'days' => (float) $this->days, 'reason' => $this->reason, 'status' => $this->status, 'levels' => $this->levels, 'pending_with' => $pending,
            'approvals' => $this->whenLoaded('approvals', fn () => $this->approvals->map(fn ($approval): array => ['level_role' => $approval->level_role, 'action' => $approval->action, 'note' => $approval->note, 'approver' => $approval->approver?->name, 'acted_at' => $approval->acted_at])),
            'attachments' => $this->whenLoaded('attachments', fn (): array => $this->attachments->map(fn ($attachment): array => ['id' => $attachment->id, 'name' => $attachment->document?->original_name, 'size_bytes' => $attachment->document?->size_bytes])->all()),
            'created_at' => $this->created_at,
        ];
    }
}
