<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OnboardingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'employee' => $this->whenLoaded('employee', fn (): array => $this->employee->only(['id', 'employee_code']) + [
                'full_name' => $this->employee->full_name,
                'department' => $this->employee->department?->name,
                'designation' => $this->employee->designation?->name,
                'joining_date' => $this->employee->joining_date?->toDateString(),
            ]),
            'status' => $this->status,
            'started_at' => $this->started_at,
            'completed_at' => $this->completed_at,
            'tasks_count' => $this->tasks_count ?? null,
            'done_count' => $this->done_count ?? null,
            'tasks' => $this->whenLoaded('tasks', fn () => $this->tasks->map(fn ($task): array => $task->only(['id', 'task_key', 'title', 'description', 'is_required', 'status', 'notes', 'completed_at']))),
        ];
    }
}
