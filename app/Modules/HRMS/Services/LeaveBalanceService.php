<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\LeaveAllocation;
use App\Modules\HRMS\Models\LeaveApplication;
use App\Modules\HRMS\Models\LeaveTransaction;
use App\Modules\HRMS\Models\LeaveType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Leave balances are a ledger: every credit and debit is a leave transaction, never an edited number.
 */
class LeaveBalanceService
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function balances(Employee $employee, int $year): array
    {
        return $this->eligibleTypes($employee)->map(function (LeaveType $type) use ($employee, $year): array {
            $ledger = LeaveTransaction::query()->where('employee_id', $employee->getKey())->where('leave_type_id', $type->getKey())->where('year', $year)->get();
            $balance = (float) $ledger->sum('days');
            $pending = $this->pendingDays($employee, $type, $year);

            return [
                'leave_type' => $type->only(['id', 'name', 'code', 'is_paid', 'allow_half_day']),
                'year' => $year,
                'credited' => (float) $ledger->where('days', '>', 0)->where('type', '!=', 'reversal')->sum('days'),
                'used' => -(float) $ledger->whereIn('type', ['deduction', 'reversal'])->sum('days'),
                'pending' => $pending, 'balance' => $balance, 'available' => $balance - $pending,
            ];
        })->values()->all();
    }

    public function balanceOf(Employee $employee, LeaveType $type, int $year): float
    {
        return (float) LeaveTransaction::query()->where('employee_id', $employee->getKey())->where('leave_type_id', $type->getKey())->where('year', $year)->sum('days');
    }

    public function pendingDays(Employee $employee, LeaveType $type, int $year): float
    {
        return (float) LeaveApplication::query()->where('employee_id', $employee->getKey())->where('leave_type_id', $type->getKey())->where('status', 'pending')
            ->whereYear('from_date', $year)->sum('days');
    }

    /**
     * @return Collection<int, LeaveType>
     */
    public function eligibleTypes(Employee $employee): Collection
    {
        return LeaveType::query()->where('company_id', $employee->company_id)->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('gender_restriction')->orWhere('gender_restriction', $employee->gender))->orderBy('name')->get();
    }

    /**
     * Grants the yearly entitlement to one employee or to every eligible active employee; safe to repeat.
     */
    public function allocate(LeaveType $type, int $year, ?Employee $employee, ?float $days, User $actor): int
    {
        return DB::transaction(function () use ($type, $year, $employee, $days, $actor): int {
            $employees = $employee !== null ? collect([$employee]) : Employee::query()->where('company_id', $type->company_id)->where('status', 'active')
                ->where('joining_date', '<=', "{$year}-12-31")->when($type->gender_restriction, fn (Builder $query) => $query->where('gender', $type->gender_restriction))->get();
            $granted = 0;

            foreach ($employees as $person) {
                if ($person->company_id !== $type->company_id || ($type->gender_restriction && $person->gender !== $type->gender_restriction)) {
                    throw ValidationException::withMessages(['employee_id' => 'This leave type does not apply to the employee.']);
                }

                if (LeaveAllocation::query()->where('employee_id', $person->getKey())->where('leave_type_id', $type->getKey())->where('year', $year)->exists()) {
                    continue;
                }

                $annual = $days ?? $this->proRata((float) $type->days_per_year, $person, $year);
                LeaveAllocation::query()->create(['employee_id' => $person->getKey(), 'leave_type_id' => $type->getKey(), 'year' => $year, 'days' => $annual]);

                if ($type->accrual_type === 'yearly') {
                    $this->credit($person, $type, $year, 'allocation', $annual, "alloc-{$year}", "Allocation for {$year}", $actor);
                }

                if ((float) $type->max_carry_forward > 0) {
                    $carry = min(max($this->balanceOf($person, $type, $year - 1), 0), (float) $type->max_carry_forward);

                    if ($carry > 0) {
                        $this->credit($person, $type, $year, 'carry_forward', $carry, "carry-{$year}", 'Carried forward from '.($year - 1), $actor);
                    }
                }

                $granted++;
            }

            $this->auditLogger->record($actor, 'hrms.leave-balance.allocated', $type, [], ['year' => $year, 'employees' => $granted]);

            return $granted;
        });
    }

    /**
     * Monthly accrual for types that accrue; each employee-type-month is credited at most once.
     */
    public function accrue(string $period, ?User $actor = null): int
    {
        $month = Carbon::createFromFormat('Y-m', $period)->startOfMonth();
        $count = 0;

        LeaveAllocation::query()->with(['employee', 'leaveType'])->where('year', $month->year)->get()->each(function (LeaveAllocation $allocation) use ($month, $period, $actor, &$count): void {
            $type = $allocation->leaveType;

            if ($type->accrual_type !== 'monthly' || ! $type->is_active || $allocation->employee->status !== 'active' || $allocation->employee->joining_date->gt($month->copy()->endOfMonth())) {
                return;
            }

            if ($this->credit($allocation->employee, $type, $month->year, 'accrual', round((float) $allocation->days / 12, 1), "accrual-{$period}", "Accrual {$period}", $actor) !== null) {
                $count++;
            }
        });

        return $count;
    }

    public function adjust(Employee $employee, LeaveType $type, int $year, string $kind, float $days, string $note, User $actor): LeaveTransaction
    {
        if ($employee->company_id !== $type->company_id) {
            throw ValidationException::withMessages(['leave_type_id' => 'This leave type does not belong to the employee\'s company.']);
        }

        if ($kind === 'opening' && $days < 0) {
            throw ValidationException::withMessages(['days' => 'An opening balance cannot be negative.']);
        }

        return DB::transaction(function () use ($employee, $type, $year, $kind, $days, $note, $actor): LeaveTransaction {
            $transaction = $this->credit($employee, $type, $year, $kind, $days, $kind === 'opening' ? "opening-{$year}" : null, $note, $actor);

            if ($transaction === null) {
                throw ValidationException::withMessages(['kind' => 'An opening balance already exists for this year. Use an adjustment instead.']);
            }

            $this->auditLogger->record($actor, "hrms.leave-balance.{$kind}", $employee, [], ['leave_type' => $type->code, 'year' => $year, 'days' => $days, 'note' => $note]);

            return $transaction;
        });
    }

    /**
     * @return Collection<int, LeaveTransaction>
     */
    public function transactions(Employee $employee, ?int $typeId, int $year): Collection
    {
        return LeaveTransaction::query()->with('leaveType:id,name,code')->where('employee_id', $employee->getKey())->where('year', $year)
            ->when($typeId, fn (Builder $query) => $query->where('leave_type_id', $typeId))->orderByDesc('id')->get();
    }

    /**
     * Writes a ledger line; returns null when the same period line already exists (idempotent credits).
     */
    public function credit(Employee $employee, LeaveType $type, int $year, string $kind, float $days, ?string $period, ?string $note, ?User $actor, ?int $applicationId = null): ?LeaveTransaction
    {
        if ($period !== null && LeaveTransaction::query()->where('employee_id', $employee->getKey())->where('leave_type_id', $type->getKey())->where('type', $kind)->where('period', $period)->exists()) {
            return null;
        }

        if ($applicationId !== null && LeaveTransaction::query()->where('application_id', $applicationId)->where('type', $kind)->exists()) {
            return null;
        }

        return LeaveTransaction::query()->create([
            'employee_id' => $employee->getKey(), 'leave_type_id' => $type->getKey(), 'year' => $year, 'type' => $kind, 'days' => $days,
            'period' => $period, 'application_id' => $applicationId, 'note' => $note, 'created_by' => $actor?->getKey(),
        ]);
    }

    private function proRata(float $annual, Employee $employee, int $year): float
    {
        if ($employee->joining_date->year < $year) {
            return $annual;
        }

        return round($annual * (13 - $employee->joining_date->month) / 12 * 2) / 2;
    }
}
