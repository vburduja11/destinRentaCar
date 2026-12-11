<?php

namespace App\Http\Controllers;

use App\Domain\Site\Seo\LandingPages;
use App\Domain\Site\Seo\PublicPages;
use App\Domain\Site\Seo\SeoPage;
use App\Domain\Site\Seo\SiteFacts;
use App\Domain\Site\SiteCatalog;
use App\Models\VehicleClass;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * /sitemap.xml (every indexable page with its lastmod, and the car photos as an image sitemap) and /robots.txt
 * (private areas out, AI crawlers welcome, plus the agency's extra lines).
 */
class SeoController
{
    /** Assistants and AI search we want to read the site (SEO part 4). */
    public const AI_CRAWLERS = ['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'PerplexityBot', 'Google-Extended', 'Applebot-Extended'];

    /** Never indexed: staff, a renter's own booking, signed links, Livewire and booking steps with a query string. */
    public const DISALLOW = ['/admin', '/my-booking', '/booking/', '/book/return', '/book/phone', '/book?', '/livewire', '/newsletter/', '/_vitals', '/agency-feed/', '/*?*signature='];

    public function sitemap(PublicPages $pages, LandingPages $landing, SiteCatalog $catalog): Response
    {
        $site = $pages->lastModified()->toDateString();
        $body = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'."\n";
        foreach ($pages->all() as $page) {
            if ($page->noindex || $page->canonical !== $page->address()) {
                continue;
            }
            $lastmod = $page->updated ? $page->updated->format('Y-m-d') : $site;
            $body .= '  <url><loc>'.e($page->canonical).'</loc><lastmod>'.$lastmod.'</lastmod>';
            foreach ($this->images($page, $landing, $catalog) as $image) {
                $body .= '<image:image><image:loc>'.e($image).'</image:loc></image:image>';
            }
            $body .= '</url>'."\n";
        }

        return response($body.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(SiteFacts $facts): Response
    {
        $disallow = array_map(fn (string $path) => "Disallow: {$path}", self::DISALLOW);
        $lines = ['User-agent: *', ...$disallow, ''];
        foreach (self::AI_CRAWLERS as $bot) {
            $lines = [...$lines, "User-agent: {$bot}", 'Allow: /', ...$disallow, ''];
        }
        // Agency › Search settings › Extra robots.txt lines.
        if ($extra = $facts->text('seo.robots_extra')) {
            $lines = [...$lines, '# Added by the agency', ...(preg_split('/\R/', $extra) ?: []), ''];
        }

        return response(implode("\n", [...$lines, 'Sitemap: '.url('/sitemap.xml'), '']), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** @return list<string> Car photos for the image sitemap: each car type page and the cars list; the hero on home. */
    private function images(SeoPage $page, LandingPages $landing, SiteCatalog $catalog): array
    {
        /** @var Collection<int, VehicleClass> $classes */
        $classes = match (true) {
            str_starts_with($page->key, 'car-') => $landing->classesFor(substr($page->key, 4)),
            $page->key === 'cars' => $catalog->classes(),
            default => collect(),
        };
        $images = $classes->map(fn (VehicleClass $c) => $c->imageUrl())->filter()->values()->all();
        if ($page->key === 'home' && is_file(public_path('images/site/hero-mustang.webp'))) {
            $images[] = asset('images/site/hero-mustang.webp');
        }

        return array_values(array_unique($images));
    }
}
