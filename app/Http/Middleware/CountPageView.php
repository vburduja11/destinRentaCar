<?php

namespace App\Http\Middleware;

use App\Domain\Site\Seo\CurrentPage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Pages without traffic" for the agency's weekly report: one count per indexable page per day, after the
 * response is sent. No cookies, no IP, nothing personal; bots and staff are not counted.
 */
class CountPageView
{
    private const BOTS = '/bot|crawl|spider|slurp|lighthouse|headless|preview|facebookexternalhit|curl|wget|python|php|monitor/i';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && $response->getStatusCode() === 200 && ! $request->hasHeader('X-Livewire')
            && ! preg_match(self::BOTS, (string) $request->userAgent()) && $request->user() === null) {
            $page = app(CurrentPage::class)->page();
            if ($page !== null && ! $page->noindex) {
                $path = '/'.ltrim((string) parse_url($page->address(), PHP_URL_PATH), '/');
                $request->attributes->set('_drc_count_path', $path);
            }
        }

        return $response;
    }

    /** After the response is sent (terminable middleware: once per request, also under long-running workers). */
    public function terminate(Request $request, Response $response): void
    {
        $path = $request->attributes->get('_drc_count_path');
        if (is_string($path)) {
            rescue(fn () => DB::table('page_views')->upsert(
                [['day' => today()->toDateString(), 'path' => $path, 'views' => 1]], ['day', 'path'], ['views' => DB::raw('views + 1')],
            ), report: false);
        }
    }
}
