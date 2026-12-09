<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeaveTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'company_id' => $this->company_id,
            'company' => $this->whenLoaded('company', fn (): array => $this->company->only(['id', 'name', 'code'])),
            'policy_id' => $this->policy_id, 'policy' => $this->whenLoaded('policy', fn (): ?array => $this->policy?->only(['id', 'name'])),
            'name' => $this->name, 'code' => $this->code, 'is_paid' => $this->is_paid, 'days_per_year' => (float) $this->days_per_year, 'accrual_type' => $this->accrual_type,
            'max_carry_forward' => (float) $this->max_carry_forward, 'max_consecutive_days' => $this->max_consecutive_days, 'min_notice_days' => $this->min_notice_days,
            'allow_half_day' => $this->allow_half_day, 'count_off_days' => $this->count_off_days, 'gender_restriction' => $this->gender_restriction, 'is_active' => $this->is_active,
        ];
    }
}
