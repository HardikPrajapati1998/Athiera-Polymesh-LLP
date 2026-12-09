<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobPostingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'requisition_id' => $this->requisition_id,
            'requisition' => $this->whenLoaded('requisition', fn (): array => $this->requisition->only(['id', 'requisition_code', 'title', 'status'])),
            'company_id' => $this->company_id,
            'title' => $this->title,
            'description' => $this->description,
            'location' => $this->location,
            'channel' => $this->channel,
            'status' => $this->status,
            'posted_at' => $this->posted_at,
            'closes_at' => $this->closes_at?->toDateString(),
            'created_at' => $this->created_at,
        ];
    }
}
