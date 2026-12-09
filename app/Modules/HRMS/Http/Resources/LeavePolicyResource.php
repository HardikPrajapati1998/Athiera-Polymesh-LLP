<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeavePolicyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'company_id' => $this->company_id,
            'company' => $this->whenLoaded('company', fn (): array => $this->company->only(['id', 'name', 'code'])),
            'name' => $this->name, 'levels' => $this->levels, 'is_default' => $this->is_default, 'is_active' => $this->is_active,
        ];
    }
}
