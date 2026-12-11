<?php

namespace App\Domain\Ops;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Checks the production settings from docs/DEPLOY-CHEMICLOUD.md in the current environment (`make prod-check`).
 * Never prints a key or a password: only whether it is set and which kind it is.
 */
class ProductionCheck
{
    public const SCHEDULE_HEARTBEAT = 'ops:schedule-heartbeat';

    public const QUEUE_HEARTBEAT = 'ops:queue-heartbeat';

    public const MIN_PHP = '8.3.0';

    /** What the app loads at run time (composer check-platform-reqs, GD for WebP, dompdf, pdo_mysql). */
    public const EXTENSIONS = ['ctype', 'curl', 'dom', 'exif', 'fileinfo', 'filter', 'gd', 'iconv', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'session', 'tokenizer', 'xml', 'xmlreader', 'zip', 'zlib'];

    /** Upload disks that hold licenses, insurance cards, agreements and inspection photos. */
    public const PRIVATE_DISKS = ['local', 'licenses', 'documents', 'inspections'];

    /** @var Closure(string): (string|false) */
    private Closure $ini;

    /** @var Closure(string): bool */
    private Closure $extensionLoaded;

    private string $phpVersion;

    /**
     * @param  (Closure(string): (string|false))|null  $ini  reads a php.ini value; tests pass their own
     * @param  (Closure(string): bool)|null  $extensionLoaded
     * @param  string|null  $userIni  contents of public/.user.ini: the web server's PHP settings on cPanel
     */
    public function __construct(?Closure $ini = null, ?string $phpVersion = null, ?Closure $extensionLoaded = null, private ?string $userIni = null)
    {
        $this->ini = $ini ?? fn (string $key) => ini_get($key);
        $this->phpVersion = $phpVersion ?? PHP_VERSION;
        // "gd-webp": GD built with WebP (every upload is converted to WebP).
        $this->extensionLoaded = $extensionLoaded ?? fn (string $ext) => $ext === 'gd-webp'
            ? function_exists('gd_info') && (bool) (gd_info()['WebP Support'] ?? false)
            : extension_loaded($ext);
    }

    /** The real server: the web server reads its upload limits from public/.user.ini. */
    public static function forThisServer(): self
    {
        $userIni = public_path('.user.ini');

        return new self(userIni: is_file($userIni) ? (string) file_get_contents($userIni) : null);
    }

    /** @return list<array{name: string, pass: bool, detail: string}> */
    public function run(bool $http = true): array
    {
        $stripeSecret = (string) config('services.stripe.secret');
        $stripeKey = (string) config('services.stripe.key');

        $checks = [
            $this->check('PHP 8.3 or newer', version_compare($this->phpVersion, self::MIN_PHP, '>='), 'PHP '.$this->phpVersion.': pick 8.4 in cPanel › Select PHP Version (and for the cron\'s php)'),
            $this->extensions(),
            $this->check('proc_open is allowed (database dump and backups)', ! in_array('proc_open', array_map('trim', explode(',', (string) ($this->ini)('disable_functions'))), true), 'proc_open is in disable_functions: ask ChemiCloud support to allow it'),
            $this->check('storage and bootstrap/cache are writable', is_writable(storage_path('framework')) && is_writable(storage_path('logs')) && is_writable(storage_path('app')) && is_writable(base_path('bootstrap/cache')), 'chmod 755 the folders (775 is not needed on cPanel: PHP runs as your user)'),
            $this->privateUploads(),
            $this->check('APP_ENV is production', config('app.env') === 'production', 'APP_ENV='.config('app.env')),
            $this->check('APP_DEBUG is off', ! config('app.debug'), 'set APP_DEBUG=false'),
            $this->check('APP_URL uses HTTPS', str_starts_with((string) config('app.url'), 'https://'), 'set APP_URL=https://…'),
            $this->check('SESSION_SECURE_COOKIE is on', (bool) config('session.secure'), 'set SESSION_SECURE_COOKIE=true'),
            $this->size('upload_max_filesize', 16),
            $this->size('post_max_size', 20),
            $this->check('Queue is not "sync"', config('queue.default') !== 'sync', 'set QUEUE_CONNECTION=database'),
            $this->heartbeat(self::QUEUE_HEARTBEAT, 'Queue worker ran a job in the last 5 minutes', 'is the schedule:run cron installed? It starts queue:work every minute'),
            $this->heartbeat(self::SCHEDULE_HEARTBEAT, 'Scheduler ran in the last 5 minutes', 'is the schedule:run cron installed?'),
            $this->check('Stripe secret key is live', (bool) preg_match('/^(sk|rk)_live_[A-Za-z0-9]{10,}/', $stripeSecret), match (true) {
                $stripeSecret === '', $stripeSecret === 'sk_live_' => 'STRIPE_SECRET is empty',
                default => 'STRIPE_SECRET is not a live key',
            }),
            $this->check('Stripe publishable key is live', (bool) preg_match('/^pk_live_[A-Za-z0-9]{10,}/', $stripeKey), in_array($stripeKey, ['', 'pk_live_'], true) ? 'STRIPE_KEY is empty' : 'STRIPE_KEY is not a live key'),
            $this->check('Stripe webhook secret is set', (bool) preg_match('/^whsec_[A-Za-z0-9]{10,}/', (string) config('services.stripe.webhook_secret')), 'add the live endpoint '.url('/stripe/webhook').' and copy its signing secret'),
            $this->check('Backup archive password is set', filled(config('backup.backup.password')), 'set BACKUP_ARCHIVE_PASSWORD (backups only run when it is set)'),
            $this->latestBackup(),
            $this->latestDump(),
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
        $web = $this->userIni !== null ? (string) (@parse_ini_string($this->userIni)[$key] ?? '') : '';

        return $this->check(
            "{$key} is at least {$minMb}M",
            $bytes === 0 && $raw === '0' || $bytes >= $minMb * 1024 * 1024 || self::bytes($web) >= $minMb * 1024 * 1024,
            "{$key} is ".($raw === false || $raw === '' ? 'not set' : $raw).' in php.ini'.($this->userIni !== null ? ' and '.($web ?: 'not set').' in public/.user.ini' : ''),
        );
    }

    /** @return array{name: string, pass: bool, detail: string} */
    private function extensions(): array
    {
        $missing = array_values(array_filter([...self::EXTENSIONS, 'gd-webp'], fn (string $ext) => ! ($this->extensionLoaded)($ext)));

        return $this->check('PHP extensions the app needs', $missing === [], 'missing: '.implode(', ', $missing).' (cPanel › Select PHP Version › Extensions)');
    }

    /** @return array{name: string, pass: bool, detail: string} */
    private function privateUploads(): array
    {
        $private = rtrim(storage_path('app/private'), '/');
        $wrong = array_values(array_filter(self::PRIVATE_DISKS, function (string $disk) use ($private) {
            $config = (array) config("filesystems.disks.{$disk}");
            $root = rtrim((string) ($config['root'] ?? ''), '/');

            return ($config['driver'] ?? null) !== 'local'
                || ($root !== $private && ! str_starts_with($root, $private.'/'))
                || ($disk !== 'local' && ($config['serve'] ?? false));
        }));
        $link = public_path('storage');
        if (is_link($link) && realpath($link) !== realpath(storage_path('app/public'))) {
            $wrong[] = 'public/storage points at '.readlink($link);
        }

        return $this->check('Uploads are on private disks', $wrong === [], 'not private: '.implode(', ', $wrong));
    }

    /** @return array{name: string, pass: bool, detail: string} */
    private function latestDump(): array
    {
        $latest = 0;
        try {
            foreach (Storage::disk('backups')->files('mysql') as $file) {
                $latest = max($latest, Storage::disk('backups')->lastModified($file));
            }
        } catch (Throwable) {
            // No dump folder yet.
        }

        return $this->check('Database dump in the last 26 hours', $latest > 0 && now()->timestamp - $latest <= 26 * 3600, $latest ? 'last dump '.now()->subSeconds(now()->timestamp - $latest)->diffForHumans() : 'no dump found; run php artisan db:dump');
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
        $sitemap = $get('/sitemap.xml');
        $robots = $get('/robots.txt');

        return [
            $this->redirects($base),
            $this->check('sitemap.xml answers', $sitemap?->status() === 200 && preg_match('/<(urlset|sitemapindex)\b/', $sitemap->body()) === 1, $sitemap ? 'status '.$sitemap->status() : "{$base} did not answer"),
            $this->check('robots.txt answers', $robots?->status() === 200 && str_contains($robots->body(), 'Sitemap:'), $robots ? 'status '.$robots->status() : "{$base} did not answer"),
            $this->check('HSTS header on the home page', str_contains(strtolower((string) $home?->header('Strict-Transport-Security')), 'max-age='), $home ? 'add Strict-Transport-Security (public/.htaccess)' : "{$base} did not answer"),
            $this->check('Home page is compressed (gzip or brotli)', in_array($encoding, ['br', 'gzip', 'zstd'], true), 'turn on mod_deflate (public/.htaccess)'),
            $this->check('/build assets cached for a year', self::maxAge($asset?->header('Cache-Control')) >= 31536000, 'add Cache-Control "public, max-age=31536000, immutable" for /build'),
            $this->check('Images cached for at least a week', self::maxAge($image?->header('Cache-Control')) >= 604800, 'add a long Cache-Control for /images'),
        ];
    }

    /**
     * http://, http://www. and https://www. all land on APP_URL in one hop (public/.htaccess).
     *
     * @return array{name: string, pass: bool, detail: string}
     */
    private function redirects(string $base): array
    {
        $host = (string) parse_url($base, PHP_URL_HOST);
        $other = str_starts_with($host, 'www.') ? substr($host, 4) : 'www.'.$host;
        $bad = [];
        foreach (["http://{$host}/", "http://{$other}/", "https://{$other}/"] as $from) {
            $r = rescue(fn () => Http::timeout(10)->withoutRedirecting()->get($from), null, false);
            if (! $r || ! in_array($r->status(), [301, 308], true) || ! str_starts_with((string) $r->header('Location'), $base.'/')) {
                $bad[] = $from.' → '.($r ? $r->status().' '.$r->header('Location') : 'no answer');
            }
        }

        return $this->check("http:// and www redirect to {$base}", $bad === [], implode('; ', $bad));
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
