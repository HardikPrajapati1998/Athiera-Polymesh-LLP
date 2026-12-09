<?php

namespace App\Modules\HRMS\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpenseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'claim_number' => $this->claim_number, 'employee_id' => $this->employee_id,
            'employee' => $this->whenLoaded('employee', fn (): array => [...$this->employee->only(['id', 'employee_code']), 'full_name' => $this->employee->full_name, 'department' => $this->employee->department?->name]),
            'category' => $this->whenLoaded('category', fn (): array => $this->category->only(['id', 'name', 'code', 'requires_receipt'])),
            'expense_date' => $this->expense_date->toDateString(), 'amount' => (float) $this->amount, 'description' => $this->description, 'status' => $this->status,
            'pending_with' => $this->status === 'submitted' ? ($this->levels[$this->current_level] ?? null) : null, 'submitted_at' => $this->submitted_at,
            'receipts' => $this->whenLoaded('receipts', fn (): array => $this->receipts->map(fn ($receipt): array => ['id' => $receipt->id, 'name' => $receipt->document?->original_name, 'size_bytes' => $receipt->document?->size_bytes])->all()),
            'approvals' => $this->whenLoaded('approvals', fn (): array => $this->approvals->map(fn ($approval): array => ['level' => $approval->level_role, 'action' => $approval->action, 'approver' => $approval->approver?->name, 'note' => $approval->note, 'at' => $approval->created_at])->all()),
            'payment' => $this->whenLoaded('payment', fn (): ?array => $this->payment === null ? null : ['amount' => (float) $this->payment->amount, 'paid_on' => $this->payment->paid_on->toDateString(), 'method' => $this->payment->method, 'reference' => $this->payment->reference, 'note' => $this->payment->note]),
        ];
    }
}
