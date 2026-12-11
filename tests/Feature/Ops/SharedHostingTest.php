<?php

use App\Domain\Ops\ProductionCheck;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\Mailable;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/* docs/DEPLOY-CHEMICLOUD.md: shared cPanel hosting, no Supervisor, the cron runs everything. */

function scheduled(string $needle): ?Event
{
    return collect(app(Schedule::class)->events())->first(fn (Event $e) => str_contains((string) $e->command, $needle));
}

it('starts a queue worker from the cron every minute, one at a time, in the background', function () {
    $worker = scheduled('queue:work');

    expect($worker)->not->toBeNull()
        ->and($worker->expression)->toBe('* * * * *')
        ->and($worker->command)->toContain('--stop-when-empty')->toContain('--max-time=55')
        ->and($worker->withoutOverlapping)->toBeTrue()
        ->and($worker->expiresAt)->toBeLessThanOrEqual(5)
        ->and($worker->runInBackground)->toBeTrue()
        // Locally and in tests the worker is started by hand (composer dev); the cron only starts it on the server.
        ->and($worker->environments)->toBe(['production', 'staging']);
});

it('dumps the database every night', function () {
    $dump = scheduled('db:dump');

    expect($dump)->not->toBeNull()
        ->and($dump->withoutOverlapping)->toBeTrue()
        ->and($dump->expression)->toBe('15 2 * * *');
});

it('writes a gzipped mysqldump to storage without the password on the command line, and keeps 14 days', function () {
    Storage::fake('backups');
    config(['database.connections.mysql.password' => 'db-secret-pass']);
    $disk = Storage::disk('backups');
    $disk->put('mysql/destin-2026-11-01-021500.sql.gz', 'old');
    touch($disk->path('mysql/destin-2026-11-01-021500.sql.gz'), now()->subDays(15)->timestamp);
    $disk->put('mysql/destin-2026-12-01-021500.sql.gz', 'recent');
    touch($disk->path('mysql/destin-2026-12-01-021500.sql.gz'), now()->subDays(9)->timestamp);

    $ran = null;
    Process::fake(function (PendingProcess $process) use (&$ran) {
        $ran = $process->command;
        preg_match('/> \'([^\']+)\'/', (string) $process->command, $m);
        file_put_contents($m[1], gzencode('-- dump'));

        return Process::result();
    });

    $this->artisan('db:dump')->assertSuccessful();

    expect($ran)->toContain('mysqldump')->toContain('--single-transaction')->toContain('--no-tablespaces')
        ->toContain('--defaults-extra-file=')->not->toContain('db-secret-pass')
        ->and($disk->exists('mysql/destin-2026-11-01-021500.sql.gz'))->toBeFalse()
        ->and($disk->exists('mysql/destin-2026-12-01-021500.sql.gz'))->toBeTrue()
        ->and(collect($disk->files('mysql'))->filter(fn ($f) => str_starts_with(basename($f), 'destin-'.now()->format('Y-m-d')))->count())->toBe(1)
        // The temporary credentials file is gone.
        ->and(glob(storage_path('app/private/.my-*.cnf')))->toBe([]);
});

it('fails loudly and keeps no empty file when mysqldump fails', function () {
    Storage::fake('backups');
    Process::fake(fn () => Process::result(errorOutput: 'Access denied', exitCode: 2));

    $this->artisan('db:dump')->assertFailed();

    expect(Storage::disk('backups')->files('mysql'))->toBe([]);
});

function sharedHostingReady(): void
{
    config([
        'app.env' => 'production', 'app.debug' => false, 'app.url' => 'https://destinrentacar.example',
        'session.secure' => true, 'queue.default' => 'database',
        'services.stripe.key' => 'pk_live_sampleOnly000000', 'services.stripe.secret' => 'sk_live_sampleOnly000000', 'services.stripe.webhook_secret' => 'whsec_sampleOnly000000',
        'backup.backup.password' => 'p', 'backup.backup.destination.disks' => ['backups'],
    ]);
    Storage::fake('backups');
    Storage::disk('backups')->put(config('backup.backup.name').'/a.zip', 'zip');
    Storage::disk('backups')->put('mysql/destin-'.now()->format('Y-m-d').'-021500.sql.gz', 'dump');
}

/** @param  array<string, mixed>  $overrides */
function hostingCheck(array $overrides = []): array
{
    $check = new ProductionCheck(
        ini: fn (string $key) => $overrides['ini'][$key] ?? ['upload_max_filesize' => '16M', 'post_max_size' => '20M', 'disable_functions' => ''][$key] ?? false,
        phpVersion: $overrides['php'] ?? '8.4.1',
        extensionLoaded: fn (string $ext) => ! in_array($ext, $overrides['missing'] ?? [], true),
        userIni: $overrides['userIni'] ?? null,
    );

    return collect($check->run(http: false))->keyBy('name')->all();
}

it('checks the PHP version, the extensions the app needs, proc_open and writable storage', function () {
    sharedHostingReady();

    $ok = hostingCheck();
    $bad = hostingCheck(['php' => '8.2.9', 'missing' => ['gd', 'intl'], 'ini' => ['disable_functions' => 'exec,proc_open']]);

    expect($ok['PHP 8.3 or newer']['pass'])->toBeTrue()
        ->and($ok['PHP extensions the app needs']['pass'])->toBeTrue()
        ->and($ok['proc_open is allowed (database dump and backups)']['pass'])->toBeTrue()
        ->and($ok['storage and bootstrap/cache are writable']['pass'])->toBeTrue()
        ->and($ok['Database dump in the last 26 hours']['pass'])->toBeTrue()
        ->and($bad['PHP 8.3 or newer']['pass'])->toBeFalse()
        ->and($bad['PHP extensions the app needs']['detail'])->toContain('gd')->toContain('intl')
        ->and($bad['proc_open is allowed (database dump and backups)']['pass'])->toBeFalse();
});

it('keeps license, insurance, document and inspection files on private disks that are never served', function () {
    sharedHostingReady();

    expect(hostingCheck()['Uploads are on private disks']['pass'])->toBeTrue();

    config(['filesystems.disks.licenses.root' => storage_path('app/public/licenses')]);
    expect(hostingCheck()['Uploads are on private disks']['detail'])->toContain('licenses');
});

it('reads the upload limits from public/.user.ini when the command-line PHP has smaller ones', function () {
    sharedHostingReady();

    $r = hostingCheck(['ini' => ['upload_max_filesize' => '2M', 'post_max_size' => '8M'], 'userIni' => "upload_max_filesize = 16M\npost_max_size = 20M\n"]);

    expect($r['upload_max_filesize is at least 16M']['pass'])->toBeTrue()
        ->and($r['post_max_size is at least 20M']['pass'])->toBeTrue();
});

it('points at the cron, not Supervisor, when the queue has stopped', function () {
    sharedHostingReady();

    expect(hostingCheck()['Queue worker ran a job in the last 5 minutes']['detail'])->toContain('cron')->not->toContain('Supervisor');
});

it('checks the redirects, the sitemap and robots.txt over HTTPS', function () {
    sharedHostingReady();
    Http::fake([
        'http://www.destinrentacar.example/*' => Http::response('', 301, ['Location' => 'https://destinrentacar.example/']),
        'http://destinrentacar.example/*' => Http::response('', 301, ['Location' => 'https://destinrentacar.example/']),
        'https://www.destinrentacar.example/*' => Http::response('', 301, ['Location' => 'https://destinrentacar.example/']),
        'https://destinrentacar.example/sitemap.xml' => Http::response('<?xml version="1.0"?><urlset></urlset>', 200),
        'https://destinrentacar.example/robots.txt' => Http::response("User-agent: *\nSitemap: https://destinrentacar.example/sitemap.xml", 200),
        '*' => Http::response('<html>', 200),
    ]);

    $r = collect((new ProductionCheck(fn () => '64M'))->run(http: true))->keyBy('name');

    expect($r['http:// and www redirect to https://destinrentacar.example']['pass'])->toBeTrue()
        ->and($r['sitemap.xml answers']['pass'])->toBeTrue()
        ->and($r['robots.txt answers']['pass'])->toBeTrue();
});

it('fails the redirect, sitemap and robots checks when the site does not answer them', function () {
    sharedHostingReady();
    Http::fake(['*' => Http::response('nope', 404)]);

    $r = collect((new ProductionCheck(fn () => '64M'))->run(http: true))->keyBy('name');
    expect($r['sitemap.xml answers']['pass'])->toBeFalse()
        ->and($r['robots.txt answers']['pass'])->toBeFalse()
        ->and($r['http:// and www redirect to https://destinrentacar.example']['pass'])->toBeFalse();
});

it('sends a test email when asked', function () {
    Mail::fake();
    config(['app.debug' => true]);

    $this->artisan('prod:check', ['--no-http' => true, '--mail' => 'owner@example.com'])
        ->expectsOutputToContain('PASS  Test email sent to owner@example.com')
        ->assertExitCode(1);

    Mail::assertSent(Mailable::class, fn (Mailable $m) => $m->hasTo('owner@example.com'));
});

it('ships an .htaccess that forces HTTPS without www, sends HSTS, compresses, caches and hides dotfiles', function () {
    $htaccess = (string) file_get_contents(public_path('.htaccess'));

    expect($htaccess)
        ->toContain('RewriteCond %{HTTPS} !=on')
        ->toContain('RewriteCond %{HTTP_HOST} ^www\.(.+)$ [NC]')
        ->toContain('Strict-Transport-Security')
        ->toContain('mod_deflate.c')->toContain('mod_brotli.c')
        ->toContain('max-age=31536000, immutable')
        ->toContain('well-known')
        ->toContain('index.php [L]');
});

it('ships PHP upload limits for the web server in public/.user.ini', function () {
    $ini = parse_ini_file(public_path('.user.ini'));

    expect(ProductionCheck::bytes((string) $ini['upload_max_filesize']))->toBeGreaterThanOrEqual(16 * 1024 * 1024)
        ->and(ProductionCheck::bytes((string) $ini['post_max_size']))->toBeGreaterThanOrEqual(20 * 1024 * 1024);
});

it('documents every production setting in .env.production.example, with no secrets in it', function () {
    $example = (string) file_get_contents(base_path('.env.production.example'));

    foreach (['APP_ENV=production', 'APP_DEBUG=false', 'APP_URL=https://destinrentacar.com', 'SESSION_SECURE_COOKIE=true',
        'QUEUE_CONNECTION=database', 'CACHE_STORE=database', 'SESSION_DRIVER=database', 'MAIL_PORT=465', 'MAIL_SCHEME=smtps',
        'DB_DATABASE=', 'DB_USERNAME=', 'DB_PASSWORD=', 'STRIPE_KEY=pk_live_', 'STRIPE_SECRET=sk_live_', 'STRIPE_WEBHOOK_SECRET=whsec_',
        'AGENCY_REPORT_TO=', 'AGENCY_FEED_TOKEN=', 'BACKUP_ARCHIVE_PASSWORD=', 'DRC_APPROVAL_LABELS=false', 'LOG_STACK=daily'] as $line) {
        expect($example)->toContain($line);
    }

    expect($example)->not->toMatch('/^(APP_KEY|DB_PASSWORD|MAIL_PASSWORD|ADMIN_PASSWORD|AGENCY_PASSWORD|BACKUP_ARCHIVE_PASSWORD)=\S+/m')
        ->and($example)->not->toMatch('/(sk|pk|rk)_live_[A-Za-z0-9]{8,}/')
        ->and($example)->not->toMatch('/whsec_[A-Za-z0-9]{8,}/');
});

it('does not take the empty Stripe placeholders from .env.production.example for live keys', function () {
    sharedHostingReady();
    config(['services.stripe.key' => 'pk_live_', 'services.stripe.secret' => 'sk_live_', 'services.stripe.webhook_secret' => 'whsec_']);

    $r = hostingCheck();

    expect($r['Stripe secret key is live']['pass'])->toBeFalse()
        ->and($r['Stripe publishable key is live']['pass'])->toBeFalse()
        ->and($r['Stripe webhook secret is set']['pass'])->toBeFalse();
});
