<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalaryComponentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'company_id' => $this->company_id, 'company' => $this->whenLoaded('company', fn (): array => $this->company->only(['id', 'name', 'code'])),
            'name' => $this->name, 'code' => $this->code, 'type' => $this->type, 'is_basic' => $this->is_basic, 'is_pf_wage' => $this->is_pf_wage,
            'is_esi_wage' => $this->is_esi_wage, 'is_taxable' => $this->is_taxable, 'sort_order' => $this->sort_order, 'is_active' => $this->is_active,
        ];
    }
}
