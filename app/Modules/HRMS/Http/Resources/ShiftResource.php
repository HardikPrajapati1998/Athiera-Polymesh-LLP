<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'company_id' => $this->company_id,
            'company' => $this->whenLoaded('company', fn (): array => $this->company->only(['id', 'name', 'code'])),
            'name' => $this->name, 'code' => $this->code,
            'start_time' => substr($this->start_time, 0, 5), 'end_time' => substr($this->end_time, 0, 5),
            'grace_minutes' => $this->grace_minutes, 'break_minutes' => $this->break_minutes,
            'full_day_minutes' => $this->full_day_minutes, 'half_day_minutes' => $this->half_day_minutes, 'overtime_after_minutes' => $this->overtime_after_minutes,
            'weekly_offs' => $this->weekly_offs ?? [0], 'is_default' => $this->is_default, 'is_active' => $this->is_active,
        ];
    }
}
