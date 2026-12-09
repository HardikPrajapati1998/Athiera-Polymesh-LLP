<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\Payslip;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\Masker;
use Dompdf\Dompdf;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class PayslipService
{
    public function __construct(private EmployeeAccess $access, private AuditLogger $auditLogger) {}

    /**
     * Payslips a user may see: their own, plus those of employees in their HR scope.
     *
     * @param  array<string, mixed>  $params
     */
    public function paginate(User $user, array $params): LengthAwarePaginator
    {
        $own = $this->access->currentEmployee($user)?->getKey();
        $query = Payslip::query()->with(['employee:id,employee_code,first_name,middle_name,last_name,department_id', 'employee.department:id,name', 'item:id,gross,total_deductions,net,payable_days,lop_days'])
            ->where(fn (Builder $visible) => $visible->where('employee_id', $own ?? 0)->orWhereHas('employee', fn (Builder $employee) => $this->hrScope($employee, $user)));

        if (filter_var($params['mine'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('employee_id', $own ?? 0);
        }

        if (filled($params['employee_id'] ?? null)) {
            $query->where('employee_id', $params['employee_id']);
        }

        if (filled($params['period'] ?? null)) {
            $query->whereDate('period', Carbon::createFromFormat('Y-m', $params['period'])->startOfMonth()->toDateString());
        }

        return $query->orderByDesc('period')->orderBy('employee_id')->paginate(min(max((int) ($params['per_page'] ?? 25), 1), 100));
    }

    public function pdf(Payslip $payslip, User $actor): string
    {
        $payslip->load(['item', 'employee.department', 'employee.designation', 'employee.bankDetail', 'employee.company']);
        $employee = $payslip->employee;
        $html = view('hrms.payslip', [
            'payslip' => $payslip, 'item' => $payslip->item, 'employee' => $employee, 'company' => $employee->company,
            'bankAccount' => Masker::mask($employee->bankDetail?->account_number),
        ])->render();
        $dompdf = new Dompdf(['isRemoteEnabled' => false, 'isPhpEnabled' => false]);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4');
        $dompdf->render();
        $this->auditLogger->record($actor, 'hrms.payslip.downloaded', $employee, [], ['number' => $payslip->number]);

        return $dompdf->output();
    }

    /**
     * Whether the user holds the HR-scope rights to see other employees' pay.
     *
     * @param  Builder<Employee>  $query
     */
    private function hrScope(Builder $query, User $user): Builder
    {
        return $user->hasPermissionTo('hrms.payroll.view') || $user->hasPermissionTo('hrms.salary.view') ? $this->access->constrain($query, $user) : $query->whereRaw('1 = 0');
    }
}
