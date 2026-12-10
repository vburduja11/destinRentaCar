<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/** QA BUG-10: /sitemap.xml (public pages only) and /robots.txt pointing at it. */
class SeoController
{
    public function sitemap(): Response
    {
        $urls = [url('/'), route('book'), route('delivery'), route('how-it-works'), route('faq'),
            route('legal', 'terms'), route('legal', 'privacy'), route('legal', 'cancellation')];
        $body = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $url) {
            $body .= '  <url><loc>'.e($url).'</loc></url>'."\n";
        }

        return response($body.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $body = implode("\n", [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /my-booking',
            'Disallow: /booking/',   // signed confirmation and agreement pages
            'Disallow: /book/return',
            '',
            'Sitemap: '.url('/sitemap.xml'),
            '',
        ]);

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
