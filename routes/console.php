<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('hrms:accrue-leave')->monthlyOn(1, '00:30');
Schedule::command('hrms:document-reminders')->dailyAt('07:00');
Schedule::command('hrms:celebrations')->dailyAt('08:00');
