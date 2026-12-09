<?php

namespace App\Modules\HRMS\Console;

use App\Modules\HRMS\Services\EmployeeDocumentService;
use App\Modules\HRMS\Services\SettingsService;
use Illuminate\Console\Command;

class DocumentRemindersCommand extends Command
{
    protected $signature = 'hrms:document-reminders {--days= : Remind about documents expiring within this many days (defaults to the setting)}';

    protected $description = 'Notify employees and managers about expiring documents; each document is reminded once.';

    public function handle(EmployeeDocumentService $documents, SettingsService $settings): int
    {
        $this->info("Sent reminders for {$documents->sendReminders((int) ($this->option('days') ?: $settings->int('documents.reminder_days')))} document(s).");

        return self::SUCCESS;
    }
}
