<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RatingScaleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'company_id' => $this->company_id, 'company' => $this->whenLoaded('company', fn (): array => $this->company->only(['id', 'name', 'code'])),
            'name' => $this->name, 'min_value' => $this->min_value, 'max_value' => $this->max_value, 'labels' => (object) ($this->labels ?? []), 'is_default' => $this->is_default, 'is_active' => $this->is_active,
        ];
    }
}
