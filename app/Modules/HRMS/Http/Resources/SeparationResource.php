<?php

namespace App\Modules\HRMS\Http\Resources;

use App\Modules\HRMS\Support\EmployeeAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SeparationResource extends JsonResource
{
    /**
     * Exit interview notes are HR-only; money is visible to the employee, HR and finance but not to approving managers.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $access = app(EmployeeAccess::class);
        $isSelf = $this->relationLoaded('employee') && $access->isSelf($user, $this->employee);
        $isHr = $this->relationLoaded('employee') && $user->hasPermissionTo('hrms.separation.update') && $access->inHrScope($user, $this->employee);
        $money = $isSelf || $isHr || $user->hasPermissionTo('hrms.separation.settle');
        $items = $this->whenLoaded('settlementItems');
        $shortfall = max($this->notice_days - $this->submitted_on->diffInDays($this->requested_last_day), 0);

        return [
            'id' => $this->id, 'employee_id' => $this->employee_id,
            'employee' => $this->whenLoaded('employee', fn (): array => [...$this->employee->only(['id', 'employee_code']), 'full_name' => $this->employee->full_name, 'department' => $this->employee->department?->name, 'designation' => $this->employee->designation?->name]),
            'type' => $this->type, 'reason' => $this->reason, 'status' => $this->status,
            'submitted_on' => $this->submitted_on->toDateString(), 'notice_days' => $this->notice_days, 'requested_last_day' => $this->requested_last_day->toDateString(),
            'approved_last_day' => $this->approved_last_day?->toDateString(), 'notice_shortfall_days' => $shortfall,
            'days_remaining' => $this->status === 'approved' && $this->approved_last_day !== null ? max((int) today()->diffInDays($this->approved_last_day, false), 0) : null,
            'decision_note' => $this->decision_note, 'decided_at' => $this->decided_at?->toIso8601String(),
            'clearances' => $this->whenLoaded('clearances', fn () => $this->clearances->map(fn ($row): array => $row->only(['id', 'department', 'status', 'note']) + ['cleared_at' => $row->cleared_at?->toIso8601String()])->values()),
            'assets' => $this->whenLoaded('assets', fn () => $this->assets->map(fn ($row): array => $row->only(['id', 'name', 'asset_tag', 'status', 'note']) + ['returned_on' => $row->returned_on?->toDateString()])->values()),
            'exit_interview' => $isHr ? ['conducted_on' => $this->exit_interview_on?->toDateString(), ...($this->exit_interview ?? [])] : null,
            'exit_interview_done' => $this->exit_interview_on !== null,
            'settlement_status' => $this->settlement_status,
            'settlement_net' => $money ? $this->settlement_net : null,
            'settlement_items' => $money && $this->relationLoaded('settlementItems') ? $this->settlementItems->map(fn ($row): array => $row->only(['id', 'kind', 'label', 'amount', 'source']))->values() : null,
            'relieving_letter_no' => $this->relieving_letter_no, 'experience_letter_no' => $this->experience_letter_no,
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
