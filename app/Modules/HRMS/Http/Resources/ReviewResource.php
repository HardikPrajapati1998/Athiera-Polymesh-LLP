<?php

namespace App\Modules\HRMS\Http\Resources;

use App\Modules\HRMS\Services\ReviewService;
use App\Modules\HRMS\Support\EmployeeAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $hidden = $this->status !== 'completed' && $this->employee_id === app(EmployeeAccess::class)->currentEmployee($request->user())?->getKey();

        return [
            'id' => $this->id, 'cycle_id' => $this->cycle_id, 'employee_id' => $this->employee_id, 'employee' => $this->whenLoaded('employee', fn (): array => [...$this->employee->only(['id', 'employee_code']), 'full_name' => $this->employee->full_name, 'department' => $this->employee->relationLoaded('department') ? $this->employee->department?->name : null]),
            'manager' => $this->whenLoaded('manager', fn (): ?array => $this->manager ? ['id' => $this->manager->id, 'full_name' => $this->manager->full_name] : null),
            'cycle' => $this->whenLoaded('cycle', fn (): array => ['id' => $this->cycle->id, 'name' => $this->cycle->name, 'period_start' => $this->cycle->period_start->toDateString(), 'period_end' => $this->cycle->period_end->toDateString(), 'self_due' => $this->cycle->self_due->toDateString(), 'manager_due' => $this->cycle->manager_due->toDateString(), 'approval_flow' => $this->cycle->approval_flow, 'status' => $this->cycle->status, 'scale' => ['min_value' => $this->cycle->ratingScale->min_value, 'max_value' => $this->cycle->ratingScale->max_value, 'labels' => $this->cycle->ratingScale->labels ?? []]]),
            'action' => $this->relationLoaded('cycle') && $this->relationLoaded('employee') ? app(ReviewService::class)->actionFor($request->user(), $this->resource) : null,
            'status' => $this->status, 'self_rating' => $this->self_rating, 'self_comment' => $this->self_comment, 'self_submitted_at' => $this->self_submitted_at,
            'manager_rating' => $hidden ? null : $this->manager_rating, 'manager_comment' => $hidden ? null : $this->manager_comment, 'final_rating' => $this->final_rating, 'decision_note' => $hidden ? null : $this->decision_note,
            'completed_at' => $this->completed_at,
            'items' => $this->whenLoaded('items', fn (): array => $this->items->map(fn ($item): array => ['id' => $item->id, 'title' => $item->title, 'weight' => $item->weight, 'self_rating' => $item->self_rating, 'self_comment' => $item->self_comment, 'manager_rating' => $hidden ? null : $item->manager_rating, 'manager_comment' => $hidden ? null : $item->manager_comment])->all()),
        ];
    }
}
