<?php

namespace App\Domain\Site\Seo;

use App\Domain\Agency\NapCheck;
use Closure;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The admin "SEO health" panel (SEO part 6): every public page checked for its title, description, JSON-LD,
 * one h1, image alt text, size and dimensions, and internal links that do not answer 200. Run by
 * `php artisan seo:health` in its own process (never inside an admin request: the page requests would share
 * the admin's session); the last result is saved for the panel.
 */
final class SeoHealth
{
    private const FILE = 'seo-health.json';

    /** Bigger than this on disk is flagged (bytes). */
    public const IMAGE_LIMIT = 250 * 1024;

    public function __construct(private readonly PublicPages $pages) {}

    /** @return array{checked_at: string, pages: list<array{url: string, title: ?string, issues: list<string>}>, nap: list<array<string, mixed>>} */
    public function run(): array
    {
        $kernel = app(Kernel::class);
        $statuses = [];
        $linkStatus = function (string $path) use ($kernel, &$statuses): int {
            return $statuses[$path] ??= rescue(fn () => $kernel->handle(Request::create(url($path)))->getStatusCode(), 500, report: false);
        };

        $pages = [];
        $titles = [];
        $descriptions = [];
        foreach ($this->pages->urls() as $url) {
            $response = $kernel->handle(Request::create($url));
            $html = (string) $response->getContent();
            $issues = $response->getStatusCode() === 200 ? $this->analyse($url, $html, $linkStatus) : ["Page answers {$response->getStatusCode()}"];
            [$title, $description] = $this->head($html);
            $titles[$title][] = $url;
            $descriptions[$description][] = $url;
            $pages[] = ['url' => $url, 'title' => $title, 'issues' => $issues];
        }

        foreach ($pages as &$page) {
            if ($page['title'] && count($titles[$page['title']]) > 1) {
                $page['issues'][] = 'Same title as another page';
            }
        }
        unset($page);

        $report = ['checked_at' => now()->toIso8601String(), 'pages' => $pages, 'nap' => app(NapCheck::class)->run()];
        Storage::disk('local')->put(self::FILE, (string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $report;
    }

    /** @return array{checked_at: string, pages: list<array{url: string, title: ?string, issues: list<string>}>, nap?: list<array{source: string, url: string, name: bool, address: bool, phone: bool}>}|null */
    public function last(): ?array
    {
        $json = Storage::disk('local')->exists(self::FILE) ? Storage::disk('local')->get(self::FILE) : null;

        return $json ? json_decode($json, true) : null;
    }

    /**
     * @param  Closure(string): int  $linkStatus  HTTP status for an internal path
     * @return list<string>
     */
    public function analyse(string $url, string $html, Closure $linkStatus): array
    {
        [$title, $description] = $this->head($html);
        $issues = [];

        if (! $title) {
            $issues[] = 'No title';
        } elseif (mb_strlen($title) > 60) {
            $issues[] = 'Title is '.mb_strlen($title).' characters (60 at most)';
        }
        if (! $description) {
            $issues[] = 'No meta description';
        } elseif (mb_strlen($description) > 155) {
            $issues[] = 'Description is '.mb_strlen($description).' characters (155 at most)';
        }

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $ld);
        if ($ld[1] === []) {
            $issues[] = 'No structured data (JSON-LD)';
        }
        foreach ($ld[1] as $json) {
            if (json_decode($json) === null) {
                $issues[] = 'Structured data that is not valid JSON';
            }
        }

        $h1 = preg_match_all('/<h1\b/i', $html);
        if ($h1 !== 1) {
            $issues[] = "{$h1} h1 headings (should be 1)";
        }

        $xpath = $this->xpath($html);
        foreach ($xpath?->query('//img') ?? [] as $img) {
            /** @var DOMElement $img */
            $src = (string) parse_url($img->getAttribute('src'), PHP_URL_PATH);
            if (! $img->hasAttribute('alt')) {
                $issues[] = "Image without alt text: {$src}";
            }
            if (! $img->hasAttribute('width') || ! $img->hasAttribute('height')) {
                $issues[] = "Image without width and height: {$src}";
            }
            $file = public_path(ltrim($src, '/'));
            if ($src !== '' && is_file($file) && filesize($file) > self::IMAGE_LIMIT) {
                $issues[] = 'Large image: '.$src.' ('.round(filesize($file) / 1024).' KB)';
            }
        }

        $host = parse_url(url('/'), PHP_URL_HOST);
        $seen = [];
        foreach ($xpath?->query('//a[@href]') ?? [] as $a) {
            /** @var DOMElement $a */
            $href = $a->getAttribute('href');
            $parts = parse_url($href);
            if ($parts === false || isset($parts['scheme']) && ! in_array($parts['scheme'], ['http', 'https'], true)) {
                continue;
            }
            if (isset($parts['host']) && $parts['host'] !== $host) {
                continue; // other sites are not ours to check
            }
            $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
            if ($path === '' || isset($seen[$path]) || str_starts_with($path, '/admin')) {
                continue;
            }
            $seen[$path] = true;
            $status = $linkStatus($path);
            if ($status >= 400) {
                $issues[] = "Broken link: {$path} ({$status})";
            }
        }

        return $issues;
    }

    /** @return array{0: ?string, 1: ?string} */
    private function head(string $html): array
    {
        $title = preg_match('#<title>(.*?)</title>#s', $html, $m) ? trim(html_entity_decode($m[1], ENT_QUOTES)) : null;
        $description = preg_match('#<meta name="description" content="([^"]*)"#', $html, $m) ? trim(html_entity_decode($m[1], ENT_QUOTES)) : null;

        return [$title ?: null, $description ?: null];
    }

    private function xpath(string $html): ?DOMXPath
    {
        try {
            $doc = new DOMDocument;
            libxml_use_internal_errors(true);
            $doc->loadHTML('<?xml encoding="utf-8"?>'.$html);
            libxml_clear_errors();

            return new DOMXPath($doc);
        } catch (Throwable) {
            return null;
        }
    }
}
