<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeSalary;
use App\Modules\HRMS\Models\SalaryComponent;
use App\Modules\HRMS\Support\EmployeeAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A salary structure is never edited: each revision is a new dated record so history stays intact.
 */
class EmployeeSalaryService
{
    public function __construct(private AuditLogger $auditLogger, private EmployeeAccess $access) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $query = EmployeeSalary::query()->with(['employee:id,employee_code,first_name,middle_name,last_name,department_id,company_id', 'employee.department:id,name', 'items.component:id,name,code,type'])
            ->whereHas('employee', fn (Builder $employee) => $this->access->constrain($employee, $user));

        if (filled($params['employee_id'] ?? null)) {
            $query->where('employee_id', $params['employee_id']);
        }

        if (filter_var($params['current'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereIn('id', EmployeeSalary::query()->selectRaw('MAX(id)')->whereDate('effective_from', '<=', now()->toDateString())->groupBy('employee_id'));
        }

        return $query->orderByDesc('effective_from')->orderByDesc('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    /**
     * @param  array{employee_id: int, effective_from: string, reason?: string|null, items: list<array{component_id: int, amount: numeric}>}  $data
     */
    public function revise(User $actor, array $data): EmployeeSalary
    {
        $employee = Employee::query()->findOrFail($data['employee_id']);

        if (! $this->access->inHrScope($actor, $employee)) {
            throw new AuthorizationException('You cannot change this employee\'s salary.');
        }

        return DB::transaction(function () use ($actor, $employee, $data): EmployeeSalary {
            $from = Carbon::parse($data['effective_from'])->startOfDay();
            $components = SalaryComponent::query()->where('company_id', $employee->company_id)->where('is_active', true)->whereIn('id', array_column($data['items'], 'component_id'))->get()->keyBy('id');
            $latest = EmployeeSalary::query()->where('employee_id', $employee->getKey())->orderByDesc('effective_from')->first();

            if ($components->count() !== count(array_unique(array_column($data['items'], 'component_id')))) {
                throw ValidationException::withMessages(['items' => 'Every component must be active and belong to the employee\'s company.']);
            }

            if (! $components->contains(fn (SalaryComponent $component): bool => $component->is_basic)) {
                throw ValidationException::withMessages(['items' => 'The structure must include the basic salary component.']);
            }

            if ($latest !== null && $from->lte($latest->effective_from)) {
                throw ValidationException::withMessages(['effective_from' => 'A revision must take effect after the current structure ('.$latest->effective_from->toDateString().').']);
            }

            if ($from->lt($employee->joining_date)) {
                throw ValidationException::withMessages(['effective_from' => 'A salary cannot start before the joining date.']);
            }

            $salary = EmployeeSalary::query()->create([
                'employee_id' => $employee->getKey(), 'effective_from' => $from->toDateString(), 'reason' => $data['reason'] ?? null,
                'monthly_gross' => collect($data['items'])->filter(fn (array $item): bool => $components[$item['component_id']]->type === 'earning')->sum('amount'),
            ]);
            $salary->items()->createMany(array_map(fn (array $item): array => ['component_id' => $item['component_id'], 'amount' => $item['amount']], $data['items']));
            $this->auditLogger->record($actor, $latest ? 'hrms.salary.revised' : 'hrms.salary.created', $employee, $latest ? ['monthly_gross' => $latest->monthly_gross] : [], ['monthly_gross' => $salary->monthly_gross, 'effective_from' => $from->toDateString()], ['reason' => $data['reason'] ?? null]);

            return $salary->load(['employee:id,employee_code,first_name,middle_name,last_name', 'items.component:id,name,code,type']);
        });
    }
}
