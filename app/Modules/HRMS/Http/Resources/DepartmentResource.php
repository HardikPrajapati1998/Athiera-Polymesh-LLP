<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DepartmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'company' => $this->whenLoaded('company', fn (): array => $this->company->only(['id', 'name', 'code'])),
            'name' => $this->name,
            'code' => $this->code,
            'head_employee_id' => $this->head_employee_id,
            'head' => $this->whenLoaded('head', fn (): ?array => $this->head ? ['id' => $this->head->id, 'name' => $this->head->full_name, 'employee_code' => $this->head->employee_code] : null),
            'description' => $this->description,
            'is_active' => $this->is_active,
            'designations_count' => $this->whenCounted('designations'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
