<?php

use App\Domain\Ops\ProductionCheck;
use App\Jobs\QueueHeartbeat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/* docs/DEPLOY.md: `make prod-check` checks the production settings in the current environment. */

function readyForProduction(): void
{
    config([
        'app.env' => 'production',
        'app.debug' => false,
        'app.url' => 'https://destinrentacar.example',
        'session.secure' => true,
        'queue.default' => 'database',
        'services.stripe.key' => 'pk_live_sampleOnly000000',
        'services.stripe.secret' => 'sk_live_sampleOnly000000',
        'services.stripe.webhook_secret' => 'whsec_sampleOnly000000',
        'backup.backup.password' => 'sample-archive-password',
        'backup.backup.destination.disks' => ['backups'],
    ]);
    Storage::fake('backups');
    Storage::disk('backups')->put(config('backup.backup.name').'/2026-12-10-02-00-00.zip', 'zip');
    Storage::disk('backups')->put('mysql/destin-2026-12-10-021500.sql.gz', 'dump');
    Cache::put(ProductionCheck::SCHEDULE_HEARTBEAT, now()->timestamp);
    Cache::put(ProductionCheck::QUEUE_HEARTBEAT, now()->timestamp);
}

function prodCheck(array $ini = ['upload_max_filesize' => '16M', 'post_max_size' => '20M']): array
{
    return collect((new ProductionCheck(fn (string $key) => $ini[$key] ?? false))->run(http: false))->keyBy('name')->all();
}

it('passes every check when the server is set up for production', function () {
    readyForProduction();

    $failed = collect(prodCheck())->where('pass', false);

    expect($failed->keys()->all())->toBe([]);
});

it('fails on debug mode, http, insecure cookies, small upload limits and the sync queue', function () {
    readyForProduction();
    config(['app.debug' => true, 'app.url' => 'http://destinrentacar.example', 'session.secure' => false, 'queue.default' => 'sync']);

    $r = prodCheck(['upload_max_filesize' => '2M', 'post_max_size' => '8M']);

    foreach (['APP_DEBUG is off', 'APP_URL uses HTTPS', 'SESSION_SECURE_COOKIE is on', 'upload_max_filesize is at least 16M', 'post_max_size is at least 20M', 'Queue is not "sync"'] as $name) {
        expect($r[$name]['pass'])->toBeFalse($name);
    }
});

it('fails on Stripe test keys without ever printing a key', function () {
    readyForProduction();
    config(['services.stripe.secret' => 'sk_test_SECRETVALUE', 'services.stripe.key' => 'pk_test_x', 'services.stripe.webhook_secret' => null]);

    $r = prodCheck();

    expect($r['Stripe secret key is live']['pass'])->toBeFalse()
        ->and($r['Stripe publishable key is live']['pass'])->toBeFalse()
        ->and($r['Stripe webhook secret is set']['pass'])->toBeFalse()
        ->and(json_encode($r))->not->toContain('SECRETVALUE');
});

it('fails when the scheduler or the queue worker has stopped, or the last backup is old', function () {
    readyForProduction();
    Cache::put(ProductionCheck::SCHEDULE_HEARTBEAT, now()->subMinutes(10)->timestamp);
    Cache::forget(ProductionCheck::QUEUE_HEARTBEAT);
    Storage::fake('backups');

    $r = prodCheck();

    expect($r['Scheduler ran in the last 5 minutes']['pass'])->toBeFalse()
        ->and($r['Queue worker ran a job in the last 5 minutes']['pass'])->toBeFalse()
        ->and($r['Backup in the last 26 hours']['pass'])->toBeFalse();
});

it('checks HSTS, compression and long cache headers over HTTPS', function () {
    readyForProduction();
    Http::fake([
        'destinrentacar.example/build/*' => Http::response('css', 200, ['Content-Encoding' => 'br', 'Cache-Control' => 'public, max-age=31536000, immutable']),
        'destinrentacar.example/images/*' => Http::response('img', 200, ['Cache-Control' => 'public, max-age=2592000']),
        'destinrentacar.example*' => Http::response('<html>', 200, ['Strict-Transport-Security' => 'max-age=31536000; includeSubDomains', 'Content-Encoding' => 'gzip']),
    ]);

    $r = collect((new ProductionCheck(fn () => '64M'))->run(http: true))->keyBy('name');

    expect($r['HSTS header on the home page']['pass'])->toBeTrue()
        ->and($r['Home page is compressed (gzip or brotli)']['pass'])->toBeTrue()
        ->and($r['/build assets cached for a year']['pass'])->toBeTrue()
        ->and($r['Images cached for at least a week']['pass'])->toBeTrue();
});

it('fails the HTTP checks when nginx sends no HSTS or cache headers', function () {
    readyForProduction();
    Http::fake(['*' => Http::response('<html>', 200)]);

    $r = collect((new ProductionCheck(fn () => '64M'))->run(http: true))->keyBy('name');
    expect($r['HSTS header on the home page']['pass'])->toBeFalse()
        ->and($r['/build assets cached for a year']['pass'])->toBeFalse();
});

it('prints pass and fail lines and exits 1 when anything fails', function () {
    config(['app.debug' => true]);

    $this->artisan('prod:check', ['--no-http' => true])
        ->expectsOutputToContain('FAIL  APP_DEBUG is off')
        ->assertExitCode(1);
});

it('records the scheduler and queue heartbeats', function () {
    Cache::forget(ProductionCheck::SCHEDULE_HEARTBEAT);
    $this->artisan('schedule:run')->assertSuccessful();
    expect(Cache::get(ProductionCheck::SCHEDULE_HEARTBEAT))->not->toBeNull();

    Cache::forget(ProductionCheck::QUEUE_HEARTBEAT);
    QueueHeartbeat::dispatchSync();
    expect(Cache::get(ProductionCheck::QUEUE_HEARTBEAT))->not->toBeNull();
    expect(DB::table('jobs')->count())->toBe(0);
});
