<?php

namespace App\Modules\HRMS\Console;

use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Services\HrmsNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class CelebrationsCommand extends Command
{
    protected $signature = 'hrms:celebrations';

    protected $description = 'Notify employees and their managers about today\'s birthdays and work anniversaries (once per day).';

    public function handle(HrmsNotifier $notifier): int
    {
        $today = today();
        $sent = 0;

        $employees = Employee::query()->with(['user', 'company:id,name', 'reportingManager.user'])->where('status', 'active')->get();

        foreach ($employees as $employee) {
            $company = $employee->company?->name ?? config('app.name');
            $manager = $employee->reportingManager?->user;

            if ($employee->date_of_birth !== null && $employee->date_of_birth->format('m-d') === $today->format('m-d') && Cache::add("hrms:celebration:birthday:{$employee->getKey()}:{$today->toDateString()}", true, now()->endOfDay())) {
                $sent += $notifier->send($notifier->employee($employee), 'birthday.today', ['employee' => $employee->first_name, 'company' => $company]);
                $sent += $notifier->send([$manager], 'birthday.team', ['employee' => $employee->full_name]);
            }

            $years = $employee->joining_date === null ? 0 : $today->year - $employee->joining_date->year;

            if ($years > 0 && $employee->joining_date->format('m-d') === $today->format('m-d') && Cache::add("hrms:celebration:anniversary:{$employee->getKey()}:{$today->toDateString()}", true, now()->endOfDay())) {
                $sent += $notifier->send($notifier->employee($employee), 'anniversary.today', ['employee' => $employee->first_name, 'years' => $years, 'company' => $company]);
                $sent += $notifier->send([$manager], 'anniversary.team', ['employee' => $employee->full_name, 'years' => $years]);
            }
        }

        $this->info("Sent {$sent} celebration notification(s).");

        return self::SUCCESS;
    }
}
