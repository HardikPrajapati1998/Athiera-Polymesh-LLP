<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PayslipResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'number' => $this->number, 'employee_id' => $this->employee_id, 'employee' => $this->whenLoaded('employee', fn (): array => [...$this->employee->only(['id', 'employee_code']), 'full_name' => $this->employee->full_name, 'department' => $this->employee->relationLoaded('department') ? $this->employee->department?->name : null]),
            'period' => $this->period->format('Y-m'), 'generated_at' => $this->generated_at,
            'gross' => $this->whenLoaded('item', fn (): float => $this->item->gross), 'total_deductions' => $this->whenLoaded('item', fn (): float => $this->item->total_deductions), 'net' => $this->whenLoaded('item', fn (): float => $this->item->net),
        ];
    }
}
