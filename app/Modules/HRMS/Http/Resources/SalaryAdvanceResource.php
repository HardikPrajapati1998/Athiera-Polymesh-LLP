<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalaryAdvanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'employee_id' => $this->employee_id, 'employee' => $this->whenLoaded('employee', fn (): array => [...$this->employee->only(['id', 'employee_code']), 'full_name' => $this->employee->full_name, 'department' => $this->employee->relationLoaded('department') ? $this->employee->department?->name : null]),
            'amount' => (float) $this->amount, 'monthly_installment' => (float) $this->monthly_installment, 'recovered' => (float) $this->recovered, 'balance' => $this->balance,
            'recovery_from' => $this->recovery_from->format('Y-m'), 'reason' => $this->reason, 'status' => $this->status,
        ];
    }
}
