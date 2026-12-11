<?php

namespace App\Domain\Agency;

use App\Domain\Settings\Policy;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * IndexNow (Bing, Yandex, Seznam…; ChatGPT search reads Bing): tells search engines a page is new or changed.
 * Only once the agency sets a key, and only from a real public host (never local or test).
 */
final class IndexNow
{
    public const ENDPOINT = 'https://api.indexnow.org/indexnow';

    public function __construct(private readonly Policy $policy) {}

    public function key(): ?string
    {
        $key = $this->policy->get('seo.indexnow_key');

        return is_string($key) && preg_match('/^[A-Za-z0-9-]{8,128}$/', $key) ? $key : null;
    }

    public function enabled(): bool
    {
        $host = (string) parse_url(url('/'), PHP_URL_HOST);

        return $this->key() !== null && (app()->runningUnitTests() || ! preg_match('/(^|\.)(localhost|test|local)$|^127\.|^\[?::1/', $host));
    }

    /** @param  list<string>  $urls  absolute URLs on this site */
    public function ping(array $urls): bool
    {
        $host = (string) parse_url(url('/'), PHP_URL_HOST);
        $urls = array_values(array_unique(array_filter($urls, fn ($u) => parse_url($u, PHP_URL_HOST) === $host)));
        if ($urls === [] || ! $this->enabled()) {
            return false;
        }

        $response = rescue(fn () => Http::timeout(10)->acceptJson()->post(self::ENDPOINT, [
            'host' => $host,
            'key' => $this->key(),
            'keyLocation' => route('indexnow.key'),
            'urlList' => array_slice($urls, 0, 10000),
        ]), null, report: false);
        $ok = $response !== null && $response->successful();
        activity('seo')->withProperties(['urls' => $urls, 'status' => $response?->status()])->log($ok ? 'IndexNow: '.count($urls).' URL(s) sent' : 'IndexNow failed');
        if (! $ok) {
            Log::warning('IndexNow ping failed', ['status' => $response?->status()]);
        }

        return $ok;
    }
}
