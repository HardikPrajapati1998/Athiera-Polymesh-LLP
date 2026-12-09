<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PayrollRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'company_id' => $this->company_id, 'company' => $this->whenLoaded('company', fn (): array => $this->company->only(['id', 'name', 'code'])),
            'period' => $this->period->format('Y-m'), 'status' => $this->status, 'employee_count' => $this->employee_count,
            'total_gross' => (float) $this->total_gross, 'total_deductions' => (float) $this->total_deductions, 'total_net' => (float) $this->total_net, 'total_employer_cost' => (float) $this->total_employer_cost,
            'validation' => $this->validation, 'calculated_at' => $this->calculated_at, 'approved_at' => $this->approved_at, 'processed_at' => $this->processed_at, 'locked_at' => $this->locked_at, 'note' => $this->note,
        ];
    }
}
