<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewCycleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'company_id' => $this->company_id, 'company' => $this->whenLoaded('company', fn (): array => $this->company->only(['id', 'name', 'code'])),
            'rating_scale_id' => $this->rating_scale_id, 'rating_scale' => $this->whenLoaded('ratingScale', fn (): array => [...$this->ratingScale->only(['id', 'name', 'min_value', 'max_value']), 'labels' => $this->ratingScale->labels ?? []]),
            'name' => $this->name, 'period_start' => $this->period_start->toDateString(), 'period_end' => $this->period_end->toDateString(), 'self_due' => $this->self_due->toDateString(), 'manager_due' => $this->manager_due->toDateString(),
            'approval_flow' => $this->approval_flow, 'status' => $this->status, 'reviews_count' => $this->whenCounted('reviews'),
        ];
    }
}
