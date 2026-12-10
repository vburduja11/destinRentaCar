<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('holds:release-expired')->everyMinute()->withoutOverlapping();
Schedule::command('licenses:purge')->dailyAt('03:15')->withoutOverlapping();
Schedule::command('deposits:run')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('emails:reminders')->hourly()->withoutOverlapping();
Schedule::command('data:prune')->dailyAt('03:30')->withoutOverlapping();
