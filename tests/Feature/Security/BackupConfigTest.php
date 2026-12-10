<?php

use Illuminate\Console\Scheduling\Schedule;

/* Notion I8: nightly encrypted backup of the database and private files, kept 30 days; never the .env. */

it('backs up the database and the private files, encrypted, kept 30 days', function () {
    expect(config('backup.backup.source.databases'))->toContain(config('database.default'))
        ->and(config('backup.backup.source.files.include'))->toBe([storage_path('app/private')])
        ->and(config('backup.backup.encryption'))->toBe('default')
        ->and(config('backup.cleanup.default_strategy.keep_all_backups_for_days'))->toBe(30);
});

it('schedules the nightly backup and clean-up only once a password is set', function () {
    $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains((string) $e->command, 'backup:'));
    expect($events)->toHaveCount(2);

    config(['backup.backup.password' => null]);
    expect($events->every(fn ($e) => ! $e->filtersPass(app())))->toBeTrue();
    config(['backup.backup.password' => 'a-long-test-password']);
    expect($events->every(fn ($e) => $e->filtersPass(app())))->toBeTrue();
});
