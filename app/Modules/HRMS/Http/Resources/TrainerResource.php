<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrainerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'company_id' => $this->company_id, 'company' => $this->whenLoaded('company', fn (): array => $this->company->only(['id', 'name', 'code'])),
            'employee_id' => $this->employee_id, 'name' => $this->name, 'email' => $this->email, 'phone' => $this->phone,
            'expertise' => $this->expertise, 'is_external' => $this->is_external, 'is_active' => $this->is_active,
        ];
    }
}
