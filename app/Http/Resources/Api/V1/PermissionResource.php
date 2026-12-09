<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PermissionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'module' => $this->module,
            'module_id' => $this->module_id,
            'module_record' => ModuleResource::make($this->whenLoaded('moduleRecord')),
            'parent_permission_id' => $this->parent_permission_id,
            'sort_order' => $this->sort_order,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'is_granted' => $this->whenPivotLoaded('user_permissions', fn (): bool => (bool) $this->pivot->is_granted),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
