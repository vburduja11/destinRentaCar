<?php

namespace App\Domain\Site\Seo;

use App\Domain\Agency\PageOverrides;
use App\Domain\Settings\BusinessIdentity;
use App\Domain\Site\SiteCatalog;
use App\Models\BusinessHour;
use App\Models\Location;
use App\Models\SeoOverride;
use App\Models\Setting;
use App\Models\VehicleClass;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Every page search engines may index, with its title (≤60), description (≤155), canonical URL, share card,
 * breadcrumbs and page-specific structured data. Anything not listed here is noindex.
 */
final class PublicPages
{
    public function __construct(
        private readonly LandingPages $landing,
        private readonly SiteFacts $facts,
        private readonly SiteCatalog $catalog,
        private readonly BusinessIdentity $business,
        private readonly Schema $schema,
        private readonly PageOverrides $overrides,
        private readonly Posts $posts,
    ) {}

    /** @return list<string> Indexable URLs, in sitemap order (noindex pages and pages pointing elsewhere left out). */
    public function urls(): array
    {
        return array_values(array_map(fn (SeoPage $p) => $p->canonical, array_filter($this->all(), fn (SeoPage $p) => ! $p->noindex && $p->canonical === $p->address())));
    }

    /** @return list<SeoPage> Every public page, including ones the agency set to noindex. */
    public function all(): array
    {
        return [...$this->builtIn(), ...$this->posts->seoPages()];
    }

    /** @return list<SeoPage> The pages made from code and settings (not guides or content pages). */
    public function builtIn(): array
    {
        $pages = [$this->page('home'), $this->page('book'), $this->page('cars.index')];
        foreach ($this->landing->carSlugs() as $slug) {
            $pages[] = $this->page('cars.show', $slug);
        }
        $pages[] = $this->page('locations.index');
        foreach ($this->landing->placeSlugs() as $slug) {
            $pages[] = $this->page('locations.show', $slug);
        }
        foreach (['delivery', 'how-it-works', 'faq'] as $name) {
            $pages[] = $this->page($name);
        }
        $pages[] = $this->page('contact');
        foreach (['terms', 'privacy', 'cancellation'] as $legal) {
            $pages[] = $this->page('legal', $legal);
        }

        return array_values(array_filter($pages));
    }

    public function forRequest(Request $request): ?SeoPage
    {
        $route = $request->route();
        $name = $route?->getName();
        if ($name === null) {
            return null;
        }
        if (in_array($name, ['guides.show', 'content.show', 'guides.index', 'authors.show'], true)) {
            return $this->posts->seoPage($name, $route->parameter('slug'));
        }

        return $this->page($name, $route->parameter('slug') ?? $route->parameter('page'));
    }

    /** Newest change to anything the public pages are built from. */
    public function lastModified(): CarbonImmutable
    {
        $dates = array_filter([
            Setting::query()->max('updated_at'),
            SeoOverride::query()->max('updated_at'),
            VehicleClass::query()->max('updated_at'),
            Location::query()->max('updated_at'),
            BusinessHour::query()->max('updated_at'),
        ]);

        return $dates === [] ? CarbonImmutable::parse('2026-12-10') : CarbonImmutable::parse(max($dates));
    }

    public function page(string $name, ?string $param = null): ?SeoPage
    {
        $brand = $this->business->name();
        $classes = $this->catalog->classes();
        $from = $this->facts->fromPrice($classes);
        $airports = $this->facts->airports()->map(fn (Location $l) => strtoupper((string) $l->code))->join(', ', ' and ');
        $home = [$brand, url('/')];

        return match ($name) {
            'home' => $this->make('home', 'Car Rental in Destin & Miramar Beach, FL', url('/'), [],
                'Rent a car in Destin and Miramar Beach, FL'.($from ? " from {$from} a day" : '').'. Free pickup at our office'.($airports ? " or delivery to {$airports} airports" : '').'. Book online.'),
            'book' => $this->make('book', 'Book a Rental Car in Destin, FL', route('book'), [$home, ['Book a car', route('book')]],
                'Pick dates and a place, choose from '.$classes->count().' cars, vans, a golf cart and a boat, and pay once by card. Every fee shown before you pay.'),
            'cars.index' => $this->make('cars', 'Rental Cars, Vans & Golf Carts in Destin', route('cars.index'), [$home, ['Cars', route('cars.index')]],
                'Every car type we rent in Destin and Miramar Beach, FL: SUVs, minivans, sports and luxury cars, passenger and cargo vans, golf carts'.($from ? ", from {$from} a day" : '').'.'),
            'cars.show' => $this->carPage((string) $param, $home),
            'locations.index' => $this->make('locations', 'Pickup Places: Airports, Destin & 30A', route('locations.index'), [$home, ['Locations', route('locations.index')]],
                'Where to get your rental car: free at our Miramar Beach office'.($airports ? ", delivered to {$airports} airports" : '').', or to your address in Destin and 30A.'),
            'locations.show' => $this->placePage((string) $param, $home),
            'delivery' => $this->make('delivery', 'Airport & Hotel Car Delivery in Destin', route('delivery'), [$home, ['Delivery & pickup', route('delivery')]],
                'Free pickup at our Miramar Beach office, or delivery'.($airports ? " to {$airports} airports" : '').' and to a hotel, home or rental on the Emerald Coast.'),
            'how-it-works' => $this->make('how-it-works', 'How Renting a Car With Us Works', route('how-it-works'), [$home, ['How it works', route('how-it-works')]],
                'Book online and pay once, upload your license, sign online, then pick up at our office or self-service at the airport. Four steps from booking to beach.',
                [$this->schema->howTo()]),
            'faq' => $this->make('faq', 'Car Rental FAQ: Age, Deposit, Airports', route('faq'), [$home, ['FAQ', route('faq')]],
                'Answers on minimum age, the deposit hold, debit cards, insurance, airport pickup, after-hours returns and cancellation at '.$brand.'.',
                [$this->schema->faqPage()]),
            'contact' => $this->make('contact', 'Contact Us · Miramar Beach Office', route('contact'), [$home, ['Contact', route('contact')]],
                'Call, text or visit '.$brand.' at '.$this->business->addressOneLine().'. Office hours, directions and a map.'),
            'legal' => match ($param) {
                'terms' => $this->make('legal-terms', 'Rental Terms', route('legal', 'terms'), [$home, ['Rental terms', route('legal', 'terms')]], "The rental terms for renting a car, van, golf cart or boat from {$brand} in Miramar Beach, Florida."),
                'privacy' => $this->make('legal-privacy', 'Privacy Policy', route('legal', 'privacy'), [$home, ['Privacy', route('legal', 'privacy')]], "How {$brand} collects, uses, protects and deletes your personal data, license photos and payment details."),
                'cancellation' => $this->make('legal-cancellation', 'Cancellation Policy', route('legal', 'cancellation'), [$home, ['Cancellation', route('legal', 'cancellation')]], 'How to cancel or change a rental car booking with '.$brand.', and what you get back. '.($this->facts->cancellation() ?? '')),
                default => null,
            },
            default => null,
        };
    }

    /** @param  array{0: string, 1: string}  $home */
    private function carPage(string $slug, array $home): ?SeoPage
    {
        $page = LandingPages::CARS[$slug] ?? null;
        $classes = $this->landing->classesFor($slug);
        if ($page === null || $classes->isEmpty()) {
            return null;
        }
        $label = $page['label'];
        $from = $this->facts->fromPrice($classes);
        $names = $classes->map(fn (VehicleClass $c) => $c->name)->join(', ', ' or ');
        $url = route('cars.show', $slug);

        return $this->make("car-{$slug}", "{$label} in Destin, FL".($from ? " from {$from}/day" : ''), $url,
            [$home, ['Cars', route('cars.index')], [$label, $url]],
            "Rent a {$page['noun']} in Destin and Miramar Beach, FL: {$names} or similar".($from ? ", from {$from} a day" : '').'. Free office pickup or airport delivery.',
            $classes->map(fn (VehicleClass $c) => $this->schema->product($c, $url))->all());
    }

    /** @param  array{0: string, 1: string}  $home */
    private function placePage(string $slug, array $home): ?SeoPage
    {
        $place = LandingPages::PLACES[$slug] ?? null;
        if ($place === null || ! in_array($slug, $this->landing->placeSlugs(), true)) {
            return null;
        }
        $url = route('locations.show', $slug);
        $crumbs = [$home, ['Locations', route('locations.index')], [$place['name'], $url]];

        if ($location = $this->landing->location($slug)) {
            $code = strtoupper((string) $location->code);
            $fee = $this->facts->feeEachWay($location);
            $short = trim(preg_replace('/\s*\(.*\)$/', '', $place['name']));

            return $this->make("place-{$slug}", "{$code} Airport Car Rental · {$short}", $url, $crumbs,
                "Rental car waiting at {$place['name']}: self-service pickup".($fee ? ", {$fee} each way" : '').'. Paperwork done online before you land.');
        }

        return $this->make("place-{$slug}", "Car Rental in {$place['name']}, FL", $url, $crumbs, $slug === 'miramar-beach'
            ? 'Rent a car in Miramar Beach, FL: free pickup and return at our office at '.$this->business->addressOneLine().'. Book online, pay once.'
            : "Rental cars delivered to your hotel, home or rental in {$place['name']}, FL, or free pickup at our Miramar Beach office. See the delivery fee.");
    }

    /**
     * @param  list<array{0: string, 1: string}>  $breadcrumbs
     * @param  list<array<string, mixed>>  $schemas
     */
    public function make(string $key, string $title, string $url, array $breadcrumbs, string $description, array $schemas = []): SeoPage
    {
        $brand = $this->business->name();
        $full = mb_strlen("{$title} · {$brand}") <= 60 ? "{$title} · {$brand}" : Str::limit($title, 59, '…');
        $description = self::trimDescription($description);
        $o = $this->overrides->for($key);

        return new SeoPage(
            $key,
            filled($o?->title) ? (string) $o->title : $full,
            filled($o?->description) ? (string) $o->description : $description,
            filled($o?->canonical) ? (string) $o->canonical : $url,
            $breadcrumbs, $schemas,
            noindex: (bool) $o?->noindex,
            h1: filled($o?->h1) ? (string) $o->h1 : null,
            intro: filled($o?->intro) ? (string) $o->intro : null,
            ogImage: filled($o?->og_image) ? (string) $o->og_image : null,
            defaultTitle: $full, defaultDescription: $description, url: $url,
        );
    }

    /** 155 characters at most, cut at a word. */
    public static function trimDescription(string $description): string
    {
        return mb_strlen($description) <= 155 ? $description : Str::limit(Str::beforeLast(Str::limit($description, 154, ''), ' '), 153, '').'…';
    }
}
