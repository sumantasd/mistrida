<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('bookings:expire-pending')->everyMinute()->withoutOverlapping();
Schedule::command('subscriptions:process-lifecycle')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('notifications:process-scheduled')->everyMinute()->withoutOverlapping();
Schedule::command('backups:run-scheduled')->hourly()->withoutOverlapping();
