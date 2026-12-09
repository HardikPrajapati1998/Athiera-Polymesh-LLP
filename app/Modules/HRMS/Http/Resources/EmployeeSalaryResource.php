<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeSalaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'employee_id' => $this->employee_id, 'employee' => $this->whenLoaded('employee', fn (): array => [...$this->employee->only(['id', 'employee_code', 'company_id']), 'full_name' => $this->employee->full_name, 'department' => $this->employee->relationLoaded('department') ? $this->employee->department?->name : null]),
            'effective_from' => $this->effective_from->toDateString(), 'reason' => $this->reason, 'monthly_gross' => (float) $this->monthly_gross,
            'items' => $this->whenLoaded('items', fn (): array => $this->items->map(fn ($item): array => ['component_id' => $item->component_id, 'name' => $item->component?->name, 'code' => $item->component?->code, 'type' => $item->component?->type, 'amount' => (float) $item->amount])->all()),
        ];
    }
}
