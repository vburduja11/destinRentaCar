<?php

use App\Domain\Site\Seo\PublicPages;
use Database\Seeders\AirportHandoffSampleSeeder;
use Database\Seeders\FleetCatalogSeeder;
use Database\Seeders\SamplePricesSeeder;
use Database\Seeders\ZipCodeSeeder;

/* SEO part 1: every public page has its own title, description, canonical, share card and one h1; sitemap, robots, old URLs. */

beforeEach(function () {
    seedSettings();
    (new FleetCatalogSeeder)->run();
    (new ZipCodeSeeder)->run();
    (new SamplePricesSeeder)->run();
    (new AirportHandoffSampleSeeder)->run();
});

function headTag(string $html, string $pattern): ?string
{
    return preg_match($pattern, $html, $m) ? html_entity_decode($m[1], ENT_QUOTES) : null;
}

it('gives every public page a unique title and description, a canonical URL and a share card', function () {
    $urls = app(PublicPages::class)->urls();
    expect($urls)->toContain(url('/'), route('book'), route('faq'), url('/cars/suv-rental'), url('/locations/destin-fort-walton-beach-airport-vps'));

    $titles = [];
    $descriptions = [];
    foreach ($urls as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        $title = headTag($html, '#<title>(.*?)</title>#s');
        $description = headTag($html, '#<meta name="description" content="([^"]*)"#');

        expect($html)->toContain('<html lang="en-US"')
            ->and($title)->not->toBeEmpty()->and(mb_strlen($title))->toBeLessThanOrEqual(60, "$url title: $title")
            ->and($description)->not->toBeEmpty()->and(mb_strlen($description))->toBeLessThanOrEqual(155, "$url description")
            ->and(headTag($html, '#<link rel="canonical" href="([^"]+)"#'))->toBe($url)
            ->and(headTag($html, '#<meta property="og:url" content="([^"]+)"#'))->toBe($url)
            ->and(headTag($html, '#<meta property="og:title" content="([^"]+)"#'))->toBe($title)
            ->and(headTag($html, '#<meta name="twitter:card" content="([^"]+)"#'))->toBe('summary_large_image')
            ->and(substr_count($html, '<h1'))->toBe(1, "$url has one h1");

        $image = headTag($html, '#<meta property="og:image" content="([^"]+)"#');
        $file = public_path(ltrim(parse_url($image, PHP_URL_PATH), '/'));
        expect($file)->toBeFile();
        [$w, $h] = getimagesize($file);
        expect([$w, $h])->toBe([1200, 630]);

        $titles[] = $title;
        $descriptions[] = $description;
    }

    expect(array_unique($titles))->toHaveCount(count($titles))
        ->and(array_unique($descriptions))->toHaveCount(count($descriptions));
});

it('keeps private pages out of search', function () {
    $this->get(route('booking.manage'))->assertSee('<meta name="robots" content="noindex', false);
    $this->get('/faq')->assertDontSee('noindex', false);
});

it('lists every public page in the sitemap with a last-modified date', function () {
    $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

    foreach (app(PublicPages::class)->urls() as $url) {
        expect($xml)->toMatch('#<url><loc>'.preg_quote(e($url), '#').'</loc><lastmod>\d{4}-\d{2}-\d{2}</lastmod>(<image:image>.*?</image:image>)*</url>#');
    }
    preg_match_all('#<loc>(.*?)</loc>#', $xml, $locs);
    expect($xml)->not->toContain('/admin')->not->toContain('/my-booking')
        ->and(collect($locs[1])->filter(fn ($u) => str_contains($u, '?'))->all())->toBe([]);
});

it('blocks private and query-string URLs in robots.txt and welcomes the AI crawlers', function () {
    $robots = $this->get('/robots.txt')->assertOk()->getContent();

    expect($robots)->toContain('Disallow: /admin', 'Disallow: /my-booking', 'Disallow: /booking/', 'Disallow: /livewire', 'Disallow: /book?', 'Sitemap: '.url('/sitemap.xml'));
    foreach (['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'PerplexityBot', 'Google-Extended', 'Applebot-Extended'] as $bot) {
        expect($robots)->toMatch("/User-agent: {$bot}\nAllow: \\//");
    }
});

it('sends the old destinrentacar.com/en addresses to their new pages for good', function (string $old, string $new) {
    $this->get($old)->assertStatus(301)->assertRedirect(url($new));
})->with([
    ['/en', '/'],
    ['/en/about', '/'],
    ['/en/contact', '/'],
    ['/en/category/11', '/book'],
    ['/en/category/12', '/cars/passenger-van-rental'],
    ['/en/category/13', '/cars/sedan-rental'],
    ['/en/category/14', '/cars/convertible-sports-car-rental'],
    ['/en/category/15', '/cars/minivan-rental'],
    ['/en/category/16', '/cars/luxury-car-rental'],
    ['/en/category/17', '/cars/golf-cart-rental'],
    ['/en/category/18', '/cars/suv-rental'],
    ['/en/category/19', '/cars/suv-rental'],
    ['/en/category/20', '/cars/cargo-van-rental'],
    ['/en/category/14/car/11?slug=ford-mustang-or-similar', '/cars/convertible-sports-car-rental'],
    ['/en/single-car/toyota-camry-or-similar', '/cars/sedan-rental'],
    ['/en/single-car/ford-transit-or-similar', '/cars/cargo-van-rental'],
    ['/en/single-car/titan-6-ev-or-similar', '/cars/golf-cart-rental'],
    ['/en/single-car/bentley-grand-tourer-or-similar', '/book'],
    ['/en/something-else', '/'],
]);

it('renders the page content in the HTML itself, with no JavaScript needed', function () {
    $this->get('/cars/suv-rental')->assertSee('Ford Expedition Max')->assertSee('Quick answer');
    $this->get(route('book'))->assertSee('Toyota Camry');
});

it('describes every car photo for people who cannot see it', function () {
    $html = $this->get('/cars/suv-rental')->getContent();
    preg_match_all('/<img\b[^>]*>/', $html, $m);

    expect($m[0])->not->toBeEmpty();
    foreach ($m[0] as $img) {
        expect($img)->toMatch('/alt="[^"]{10,}"/');
    }
    expect($html)->toContain('alt="Ford Expedition Max SUV rental in Destin, FL"');
});
