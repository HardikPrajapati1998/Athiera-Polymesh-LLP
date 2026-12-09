<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PayrollAdjustmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'employee_id' => $this->employee_id, 'employee' => $this->whenLoaded('employee', fn (): array => [...$this->employee->only(['id', 'employee_code']), 'full_name' => $this->employee->full_name, 'department' => $this->employee->relationLoaded('department') ? $this->employee->department?->name : null]),
            'period' => $this->period->format('Y-m'), 'type' => $this->type, 'amount' => (float) $this->amount, 'description' => $this->description, 'paid' => $this->payroll_item_id !== null,
        ];
    }
}
