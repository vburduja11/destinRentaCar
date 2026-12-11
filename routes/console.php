<?php

use App\Domain\Ops\ProductionCheck;
use App\Jobs\QueueHeartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('holds:release-expired')->everyMinute()->withoutOverlapping();
Schedule::command('licenses:purge')->dailyAt('03:15')->withoutOverlapping();
Schedule::command('deposits:run')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('emails:reminders')->hourly()->withoutOverlapping();
Schedule::command('data:prune')->dailyAt('03:30')->withoutOverlapping();
// Notion I8: nightly encrypted backup, kept 30 days. Runs only when BACKUP_ARCHIVE_PASSWORD is set.
Schedule::command('backup:run')->dailyAt('02:00')->withoutOverlapping()->when(fn () => filled(config('backup.backup.password')));
Schedule::command('backup:clean')->dailyAt('02:45')->withoutOverlapping()->when(fn () => filled(config('backup.backup.password')));
// Spec §10 (QA BUG-05): nightly Stripe vs admin check, after the night's holds and releases have settled.
Schedule::command('stripe:reconcile')->dailyAt('04:00')->timezone('America/Chicago')->withoutOverlapping();
// Rule 23 (QA BUG-07): a license waiting past the approval target reminds staff once.
Schedule::command('licenses:remind')->hourly()->withoutOverlapping();
Schedule::command('documents:check-expiry')->dailyAt('01:30')->timezone('America/Chicago')->withoutOverlapping();
Schedule::command('seo:health')->dailyAt('05:00')->timezone('America/Chicago')->withoutOverlapping();
// SEO phase 2: the agency's weekly report (after Monday's health check).
Schedule::command('agency:weekly-report')->weeklyOn(1, '07:00')->timezone('America/Chicago')->withoutOverlapping();
// `make prod-check` (docs/DEPLOY.md): proof that the cron and the queue worker are running.
Schedule::call(fn () => Cache::put(ProductionCheck::SCHEDULE_HEARTBEAT, now()->timestamp, now()->addDay()))->everyMinute()->name('ops:schedule-heartbeat');
Schedule::job(new QueueHeartbeat)->everyMinute()->name('ops:queue-heartbeat');
// docs/DEPLOY-CHEMICLOUD.md: nightly gzipped mysqldump in storage/app/backups/mysql, kept DRC_KEEP_DB_DUMP_DAYS (14).
Schedule::command('db:dump')->dailyAt('02:15')->withoutOverlapping();
// Shared hosting has no Supervisor: the cron starts a worker every minute that empties the queue (emails, IndexNow,
// reports, photo conversion) and stops before the next one. The lock expires after 5 minutes if a worker is killed.
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=3 --sleep=3')
    ->everyMinute()->withoutOverlapping(5)->runInBackground()->environments(['production', 'staging'])
    ->name('ops:queue-worker');
