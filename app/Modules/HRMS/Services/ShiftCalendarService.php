<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\ShiftResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ShiftCalendarService
{
    public function __construct(private EmployeeAccess $access, private ShiftResolver $resolver) {}

    /**
     * Per-employee shift for every day of a month.
     *
     * @param  array<string, mixed>  $params
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function month(User $user, array $params): array
    {
        $month = Carbon::createFromFormat('Y-m', $params['month'] ?? now()->format('Y-m'))->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $query = $this->access->constrain(Employee::query(), $user)->whereIn('status', ['active', 'on_notice']);

        foreach (['employee_id' => 'id', 'company_id' => 'company_id', 'department_id' => 'department_id'] as $param => $column) {
            if (filled($params[$param] ?? null)) {
                $query->where($column, $params[$param]);
            }
        }

        if (filter_var($params['mine'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('id', $this->access->currentEmployee($user)?->getKey() ?? 0);
        }

        if (filled($params['search'] ?? null)) {
            $term = '%'.addcslashes(trim((string) $params['search']), '%_\\').'%';
            $query->where(fn (Builder $nested) => $nested->where('employee_code', 'like', $term)->orWhere('first_name', 'like', $term)->orWhere('last_name', 'like', $term));
        }

        $page = $query->with('department:id,name')->orderBy('first_name')->orderBy('id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
        $rows = $page->getCollection()->map(fn (Employee $employee): array => [
            'id' => $employee->id,
            'employee' => ['id' => $employee->id, 'employee_code' => $employee->employee_code, 'full_name' => $employee->full_name, 'department' => $employee->department?->name],
            'days' => collect($this->resolver->range($employee, $month, $end))->map(fn (array $info): array => [
                'shift' => $info['shift'] ? [...$info['shift']->only(['id', 'name', 'code']), 'start_time' => substr($info['shift']->start_time, 0, 5), 'end_time' => substr($info['shift']->end_time, 0, 5)] : null,
                'off' => $info['off'], 'source' => $info['source'],
            ])->all(),
        ])->values()->all();

        return ['data' => $rows, 'meta' => ['month' => $month->format('Y-m'), 'total' => $page->total(), 'last_page' => $page->lastPage(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage()]];
    }
}
