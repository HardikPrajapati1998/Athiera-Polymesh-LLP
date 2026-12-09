<?php

namespace App\Modules\HRMS\Console;

use App\Modules\HRMS\Services\LeaveBalanceService;
use Illuminate\Console\Command;

class AccrueLeaveCommand extends Command
{
    protected $signature = 'hrms:accrue-leave {--month= : Month to accrue as YYYY-MM (defaults to the current month)}';

    protected $description = 'Credit monthly accrual leave balances; safe to run more than once.';

    public function handle(LeaveBalanceService $balances): int
    {
        $month = $this->option('month') ?: now()->format('Y-m');
        $this->info("Credited {$balances->accrue($month)} accrual(s) for {$month}.");

        return self::SUCCESS;
    }
}
