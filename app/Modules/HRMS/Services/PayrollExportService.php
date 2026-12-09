<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\PayrollRun;
use App\Modules\HRMS\Support\Masker;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollExportService
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * Bank transfer statement (CSV) for an approved or processed run.
     */
    public function bankStatement(PayrollRun $run, User $actor): StreamedResponse
    {
        if (! in_array($run->status, ['approved', 'processed', 'locked'], true)) {
            throw ValidationException::withMessages(['status' => 'The bank statement is available once the payroll is approved.']);
        }

        $this->auditLogger->record($actor, 'hrms.payroll.bank-statement', $run, [], ['period' => $run->period->format('Y-m')]);

        return response()->streamDownload(function () use ($run): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Employee ID', 'Employee name', 'Account holder', 'Bank', 'Account number', 'IFSC', 'Net pay', 'Narration']);

            $run->items()->with(['employee.bankDetail'])->orderBy('employee_id')->chunk(200, function ($items) use ($out, $run): void {
                foreach ($items as $item) {
                    $bank = $item->employee->bankDetail;
                    fputcsv($out, array_map([Masker::class, 'safeCell'], [
                        $item->employee->employee_code, $item->employee->full_name, $bank?->account_holder_name, $bank?->bank_name, $bank?->account_number, $bank?->ifsc_code,
                        number_format($item->net, 2, '.', ''), 'Salary '.$run->period->format('M Y'),
                    ]));
                }
            });
            fclose($out);
        }, 'bank-statement-'.$run->period->format('Y-m').'.csv', ['Content-Type' => 'text/csv']);
    }
}
