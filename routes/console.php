<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('appointments:send-reminders')->daily();
Schedule::command('appointments:expire-unconfirmed')->everyMinute()->withoutOverlapping();
Schedule::command('opd:send-followup-reminders')->dailyAt('08:00')->withoutOverlapping();
