<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeDocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'employee' => $this->whenLoaded('employee', fn (): array => [...$this->employee->only(['id', 'employee_code']), 'full_name' => $this->employee->full_name]),
            'category' => $this->category,
            'title' => $this->title,
            'original_name' => $this->document?->original_name,
            'mime_type' => $this->document?->mime_type,
            'size_bytes' => $this->document?->size_bytes,
            'expiry_date' => $this->expiry_date?->toDateString(),
            'verified_at' => $this->verified_at,
            'status' => $this->status, 'verification_note' => $this->verification_note, 'is_current' => $this->is_current, 'renewal_of_id' => $this->renewal_of_id,
            'days_to_expiry' => $this->expiry_date === null ? null : (int) today()->diffInDays($this->expiry_date, false),
            'created_at' => $this->created_at,
        ];
    }
}
