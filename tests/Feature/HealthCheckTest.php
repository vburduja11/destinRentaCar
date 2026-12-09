<?php

use Illuminate\Support\Facades\DB;

it('returns 200 from the health check route', function () {
    $this->get('/up')->assertOk();
});

it('boots on MySQL, not SQLite', function () {
    expect(DB::connection()->getDriverName())->toBe('mysql');

    $version = DB::selectOne('select version() as v')->v;
    expect($version)->toStartWith('8.4');
});

it('uses utf8mb4 and InnoDB', function () {
    expect(config('database.connections.mysql.charset'))->toBe('utf8mb4');
    expect(DB::selectOne('select @@default_storage_engine as e')->e)->toBe('InnoDB');
});

it('uses the database driver for queue, cache and sessions', function () {
    // phpunit.xml overrides these for speed in tests, so check the app defaults.
    $env = file_get_contents(base_path('.env.example'));

    expect($env)->toContain('QUEUE_CONNECTION=database')
        ->toContain('CACHE_STORE=database')
        ->toContain('SESSION_DRIVER=database');
});
