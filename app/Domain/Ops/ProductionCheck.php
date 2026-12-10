<?php

namespace App\Domain\Ops;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Checks the production settings from docs/DEPLOY.md in the current environment (`make prod-check`).
 * Never prints a key or a password: only whether it is set and which kind it is.
 */
class ProductionCheck
{
    public const SCHEDULE_HEARTBEAT = 'ops:schedule-heartbeat';

    public const QUEUE_HEARTBEAT = 'ops:queue-heartbeat';

    /** @var Closure(string): (string|false) */
    private Closure $ini;

    /** @param  (Closure(string): (string|false))|null  $ini  reads a php.ini value; tests pass their own */
    public function __construct(?Closure $ini = null)
    {
        $this->ini = $ini ?? fn (string $key) => ini_get($key);
    }

    /** @return list<array{name: string, pass: bool, detail: string}> */
    public function run(bool $http = true): array
    {
        $stripeSecret = (string) config('services.stripe.secret');
        $stripeKey = (string) config('services.stripe.key');

        $checks = [
            $this->check('APP_ENV is production', config('app.env') === 'production', 'APP_ENV='.config('app.env')),
            $this->check('APP_DEBUG is off', ! config('app.debug'), 'set APP_DEBUG=false'),
            $this->check('APP_URL uses HTTPS', str_starts_with((string) config('app.url'), 'https://'), 'set APP_URL=https://…'),
            $this->check('SESSION_SECURE_COOKIE is on', (bool) config('session.secure'), 'set SESSION_SECURE_COOKIE=true'),
            $this->size('upload_max_filesize', 16),
            $this->size('post_max_size', 20),
            $this->check('Queue is not "sync"', config('queue.default') !== 'sync', 'set QUEUE_CONNECTION=database and run the Supervisor worker'),
            $this->heartbeat(self::QUEUE_HEARTBEAT, 'Queue worker ran a job in the last 5 minutes', 'is Supervisor running queue:work?'),
            $this->heartbeat(self::SCHEDULE_HEARTBEAT, 'Scheduler ran in the last 5 minutes', 'is the schedule:run cron installed?'),
            $this->check('Stripe secret key is live', (bool) preg_match('/^(sk|rk)_live_/', $stripeSecret), $stripeSecret === '' ? 'STRIPE_SECRET is empty' : 'STRIPE_SECRET is a test key'),
            $this->check('Stripe publishable key is live', str_starts_with($stripeKey, 'pk_live_'), $stripeKey === '' ? 'STRIPE_KEY is empty' : 'STRIPE_KEY is a test key'),
            $this->check('Stripe webhook secret is set', str_starts_with((string) config('services.stripe.webhook_secret'), 'whsec_'), 'add the live endpoint '.url('/stripe/webhook').' and copy its signing secret'),
            $this->check('Backup archive password is set', filled(config('backup.backup.password')), 'set BACKUP_ARCHIVE_PASSWORD (backups only run when it is set)'),
            $this->latestBackup(),
        ];

        if ($http) {
            array_push($checks, ...$this->httpChecks());
        }

        return $checks;
    }

    /** @return array{name: string, pass: bool, detail: string} */
    private function check(string $name, bool $pass, string $detail = ''): array
    {
        return ['name' => $name, 'pass' => $pass, 'detail' => $pass ? '' : $detail];
    }

    /** @return array{name: string, pass: bool, detail: string} */
    private function size(string $key, int $minMb): array
    {
        $raw = ($this->ini)($key);
        $bytes = self::bytes($raw === false ? '' : $raw);

        return $this->check("{$key} is at least {$minMb}M", $bytes === 0 && $raw === '0' || $bytes >= $minMb * 1024 * 1024, "{$key} is ".($raw === false || $raw === '' ? 'not set' : $raw).' in php.ini (check the PHP-FPM one too)');
    }

    public static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || ! preg_match('/^(\d+)\s*([KMG]?)/i', $value, $m)) {
            return 0;
        }

        return (int) $m[1] * match (strtoupper($m[2])) {
            'G' => 1024 ** 3,
            'M' => 1024 ** 2,
            'K' => 1024,
            default => 1,
        };
    }

    /** @return array{name: string, pass: bool, detail: string} */
    private function heartbeat(string $key, string $name, string $hint): array
    {
        $at = Cache::get($key);

        return $this->check($name, is_numeric($at) && now()->timestamp - (int) $at <= 300, ($at ? 'last seen '.now()->subSeconds(now()->timestamp - (int) $at)->diffForHumans() : 'never seen').'; '.$hint);
    }

    /** @return array{name: string, pass: bool, detail: string} */
    private function latestBackup(): array
    {
        $latest = 0;
        foreach ((array) config('backup.backup.destination.disks') as $disk) {
            try {
                foreach (Storage::disk($disk)->allFiles((string) config('backup.backup.name')) as $file) {
                    $latest = max($latest, Storage::disk($disk)->lastModified($file));
                }
            } catch (Throwable) {
                // A disk that can't be read counts as no backup.
            }
        }

        return $this->check('Backup in the last 26 hours', $latest > 0 && now()->timestamp - $latest <= 26 * 3600, $latest ? 'last backup '.now()->subSeconds(now()->timestamp - $latest)->diffForHumans() : 'no backup found; run php artisan backup:run');
    }

    /** @return list<array{name: string, pass: bool, detail: string}> */
    private function httpChecks(): array
    {
        $base = rtrim((string) config('app.url'), '/');
        $get = fn (string $path) => rescue(fn () => Http::timeout(10)->withHeaders(['Accept-Encoding' => 'br, gzip'])->get($base.$path), null, false);

        $home = $get('/');
        $asset = $get('/build/'.$this->buildAsset());
        $image = $get('/images/site/hero-mustang-768.webp');

        $encoding = strtolower((string) $home?->header('Content-Encoding'));

        return [
            $this->check('HSTS header on the home page', str_contains(strtolower((string) $home?->header('Strict-Transport-Security')), 'max-age='), $home ? 'add Strict-Transport-Security in nginx' : "{$base} did not answer"),
            $this->check('Home page is compressed (gzip or brotli)', in_array($encoding, ['br', 'gzip', 'zstd'], true), 'turn on gzip and brotli in nginx'),
            $this->check('/build assets cached for a year', self::maxAge($asset?->header('Cache-Control')) >= 31536000, 'add Cache-Control "public, max-age=31536000, immutable" for /build'),
            $this->check('Images cached for at least a week', self::maxAge($image?->header('Cache-Control')) >= 604800, 'add a long Cache-Control for /images'),
        ];
    }

    private function buildAsset(): string
    {
        $manifest = public_path('build/manifest.json');
        $files = is_file($manifest) ? array_column((array) json_decode((string) file_get_contents($manifest), true), 'file') : [];

        return collect($files)->first(fn ($f) => str_ends_with((string) $f, '.css')) ?? 'manifest.json';
    }

    private static function maxAge(?string $header): int
    {
        return preg_match('/max-age=(\d+)/', (string) $header, $m) ? (int) $m[1] : 0;
    }
}
