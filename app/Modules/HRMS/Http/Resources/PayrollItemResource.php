<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PayrollItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'run_id' => $this->run_id, 'employee_id' => $this->employee_id, 'employee' => $this->whenLoaded('employee', fn (): array => [...$this->employee->only(['id', 'employee_code']), 'full_name' => $this->employee->full_name, 'department' => $this->employee->relationLoaded('department') ? $this->employee->department?->name : null]),
            'period' => $this->period->format('Y-m'), 'calendar_days' => $this->calendar_days, 'payable_days' => $this->payable_days, 'lop_days' => $this->lop_days, 'overtime_minutes' => $this->overtime_minutes,
            'gross' => $this->gross, 'total_deductions' => $this->total_deductions, 'net' => $this->net, 'employer_contribution' => $this->employer_contribution,
            'manual_adjustment' => $this->manual_adjustment, 'adjustment_reason' => $this->adjustment_reason,
            'earnings' => $this->earnings, 'deductions' => $this->deductions, 'employer' => $this->employer, 'warnings' => $this->warnings ?? [],
        ];
    }
}
