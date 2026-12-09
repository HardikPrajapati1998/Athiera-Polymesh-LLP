<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Support\Masker;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams the employee list (excluding bank, identity and salary data) as XLSX or CSV.
 */
class EmployeeExporter
{
    public function __construct(private EmployeeService $employees) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function download(User $user, array $params, string $format): StreamedResponse
    {
        $isCsv = $format === 'csv';
        $filename = 'employees-'.now()->format('Ymd-His').($isCsv ? '.csv' : '.xlsx');

        return new StreamedResponse(function () use ($user, $params, $isCsv): void {
            $writer = $isCsv ? new CsvWriter : new XlsxWriter;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues(['Employee ID', 'Name', 'Email', 'Mobile', 'Company', 'Branch', 'Department', 'Designation', 'Joining Date', 'Employment Type', 'Reporting Manager', 'Status']));

            $this->employees->filteredQuery($user, $params)->chunk(500, function ($chunk) use ($writer): void {
                /** @var Employee $employee */
                foreach ($chunk as $employee) {
                    $writer->addRow(Row::fromValues(array_map([Masker::class, 'safeCell'], [
                        $employee->employee_code,
                        $employee->full_name,
                        $employee->email,
                        $employee->mobile,
                        $employee->company?->name,
                        $employee->branch?->name,
                        $employee->department?->name,
                        $employee->designation?->name,
                        $employee->joining_date?->toDateString(),
                        str_replace('_', ' ', $employee->employment_type),
                        $employee->reportingManager?->full_name,
                        str_replace('_', ' ', $employee->status),
                    ])));
                }
            });

            $writer->close();
        }, 200, [
            'Content-Type' => $isCsv ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
