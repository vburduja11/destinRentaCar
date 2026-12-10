<?php

namespace App\Http\Controllers;

use App\Domain\Site\Seo\PublicPages;
use Illuminate\Http\Response;

/** /sitemap.xml (every indexable page, with lastmod) and /robots.txt (private areas out, AI crawlers welcome). */
class SeoController
{
    /** Assistants and AI search we want to read the site (SEO part 4). */
    public const AI_CRAWLERS = ['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'PerplexityBot', 'Google-Extended', 'Applebot-Extended'];

    /** Never indexed: staff, a renter's own booking, signed links, Livewire and booking steps with a query string. */
    public const DISALLOW = ['/admin', '/my-booking', '/booking/', '/book/return', '/book/phone', '/book?', '/livewire', '/newsletter/', '/*?*signature='];

    public function sitemap(PublicPages $pages): Response
    {
        $lastmod = $pages->lastModified()->toDateString();
        $body = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($pages->urls() as $url) {
            $body .= '  <url><loc>'.e($url).'</loc><lastmod>'.$lastmod.'</lastmod></url>'."\n";
        }

        return response($body.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $disallow = array_map(fn (string $path) => "Disallow: {$path}", self::DISALLOW);
        $lines = ['User-agent: *', ...$disallow, ''];
        foreach (self::AI_CRAWLERS as $bot) {
            $lines = [...$lines, "User-agent: {$bot}", 'Allow: /', ...$disallow, ''];
        }

        return response(implode("\n", [...$lines, 'Sitemap: '.url('/sitemap.xml'), '']), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
