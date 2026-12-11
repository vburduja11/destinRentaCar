<?php

namespace App\Domain\Site\Seo;

use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use App\Domain\Site\BusinessSchema;
use App\Domain\Site\Faq;
use App\Domain\Site\FaqCatalog;
use App\Domain\Site\HowItWorks;
use App\Domain\Site\SiteCatalog;
use App\Models\Location;
use App\Models\VehicleClass;

/**
 * schema.org JSON-LD, from the settings and the fleet only. Social links are listed only when they are real
 * (never example.com or a test domain).
 */
final class Schema
{
    /** Where we drive (owner's list). */
    public const AREA_SERVED = ['Destin', 'Miramar Beach', '30A', 'Seaside', 'Santa Rosa Beach', 'Grayton Beach', 'WaterColor', 'Fort Walton Beach', 'Panama City Beach'];

    public function __construct(
        private readonly BusinessSchema $business,
        private readonly BusinessIdentity $identity,
        private readonly SiteCatalog $catalog,
        private readonly FaqCatalog $faqs,
        private readonly HowItWorks $howItWorks,
        private readonly Policy $policy,
    ) {}

    /** @return list<array<string, mixed>> AutoRental, WebSite and Organization: on every public page. */
    public function siteWide(): array
    {
        $rental = $this->business->autoRental();
        $rental['@id'] = url('/').'#business';
        $rental['areaServed'] = array_map(fn (string $n) => ['@type' => 'Place', 'name' => $n], $this->areaServed());
        $rental['priceRange'] = $this->text('seo.price_range');
        $rates = $this->catalog->classes()->pluck('daily_rate_cents')->filter();
        if ($rental['priceRange'] === null && $rates->isNotEmpty()) {
            $rental['priceRange'] = SiteFacts::dollars((int) $rates->min()).'–'.SiteFacts::dollars((int) $rates->max()).' per day';
        }
        if ($geo = $this->geo()) {
            $rental['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => $geo[0], 'longitude' => $geo[1]];
        }
        if ($map = $this->text('seo.gbp_url')) {
            $rental['hasMap'] = $map;
        }
        if ($same = $this->sameAs()) {
            $rental['sameAs'] = $same;
        }
        // Only a real rating the agency typed in (Agency › Search settings); never estimated.
        if ($rating = $this->rating()) {
            $rental['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => $rating[0], 'reviewCount' => $rating[1], 'bestRating' => 5, 'worstRating' => 1];
        }
        $rental = array_filter($rental, fn ($v) => $v !== null);
        $rental['parentOrganization'] = ['@id' => url('/').'#organization'];

        return [
            $rental,
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                '@id' => url('/').'#website',
                'name' => $this->identity->name(),
                'url' => url('/'),
                'inLanguage' => 'en-US',
                'publisher' => ['@id' => url('/').'#organization'],
            ],
            array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                '@id' => url('/').'#organization',
                'name' => $this->identity->name(),
                'legalName' => $this->identity->legalName(),
                'url' => url('/'),
                'logo' => asset('images/logo-mark.svg'),
                'telephone' => $this->identity->phoneE164(),
                'email' => $this->identity->email(),
                'sameAs' => $this->sameAs() ?: null,
            ]),
        ];
    }

    /** @return list<string> Encoded JSON-LD blocks for the page head: site-wide, breadcrumbs, then the page's own. */
    public function forPage(SeoPage $page): array
    {
        $nodes = [...$this->siteWide(), ...($page->breadcrumbs !== [] ? [$this->breadcrumbs($page->breadcrumbs)] : []), ...$page->schemas];

        return array_map(fn (array $node) => (string) json_encode(['@context' => 'https://schema.org'] + $node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP), $nodes);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $crumbs
     * @return array<string, mixed>
     */
    public function breadcrumbs(array $crumbs): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn (array $c, int $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1]], $crumbs, array_keys($crumbs)),
        ];
    }

    /**
     * Only answered questions: ones still waiting for the owner are left out.
     *
     * @return array<string, mixed>
     */
    public function faqPage(): array
    {
        $faqs = collect($this->faqs->grouped())->flatten(1)->reject(fn (Faq $f) => $f->pending)->unique('question')->values();

        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $faqs->map(fn (Faq $f) => ['@type' => 'Question', 'name' => $f->question, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f->answer]])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function howTo(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'HowTo',
            'name' => 'How to rent a car from '.$this->identity->name(),
            'step' => array_map(fn (array $s, int $i) => ['@type' => 'HowToStep', 'position' => $i + 1, 'name' => $s['title'], 'text' => $s['text'], 'url' => route('how-it-works').'#step-'.($i + 1)], $steps = $this->howItWorks->steps(), array_keys($steps)),
        ];
    }

    /** @return array<string, mixed> */
    public function product(VehicleClass $class, string $pageUrl): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $class->name.' or similar',
            'description' => $class->description,
            'image' => $class->imageUrl(),
            'brand' => $class->make ? ['@type' => 'Brand', 'name' => $class->make] : null,
            'category' => $class->category->singular(),
            'offers' => $class->daily_rate_cents ? [
                '@type' => 'Offer',
                'price' => number_format($class->daily_rate_cents / 100, 2, '.', ''),
                'priceCurrency' => 'USD',
                'priceSpecification' => ['@type' => 'UnitPriceSpecification', 'price' => number_format($class->daily_rate_cents / 100, 2, '.', ''), 'priceCurrency' => 'USD', 'unitText' => 'DAY'],
                'availability' => 'https://schema.org/InStock',
                'url' => $pageUrl,
                'seller' => ['@id' => url('/').'#business'],
            ] : null,
        ]);
    }

    /** @return list<string> Where we drive: the agency's list, or the owner's. */
    public function areaServed(): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->text('seo.area_served')) ?: [])));

        return $lines !== [] ? $lines : self::AREA_SERVED;
    }

    /** @return array{0: float, 1: float}|null The office coordinates: the office place first, then Agency › Search settings. */
    public function geo(): ?array
    {
        $office = $this->catalog->office();
        if ($office instanceof Location && $office->latitude !== null && $office->longitude !== null) {
            return [(float) $office->latitude, (float) $office->longitude];
        }
        $lat = $this->text('seo.latitude');
        $lng = $this->text('seo.longitude');

        return is_numeric($lat) && is_numeric($lng) && abs((float) $lat) <= 90 && abs((float) $lng) <= 180 ? [(float) $lat, (float) $lng] : null;
    }

    /** @return array{0: float, 1: int}|null [rating, count]: only when both are real values set by the agency. */
    public function rating(): ?array
    {
        $value = $this->text('seo.rating_value');
        $count = $this->text('seo.rating_count');
        if (! is_numeric($value) || ! ctype_digit((string) $count) || (float) $value < 1 || (float) $value > 5 || (int) $count < 1) {
            return null;
        }

        return [round((float) $value, 1), (int) $count];
    }

    /** @return list<string> */
    public function sameAs(): array
    {
        $extra = preg_split('/\R/', (string) $this->text('seo.same_as')) ?: [];

        return array_values(array_unique(array_filter(
            array_map(fn ($u) => is_string($u) ? trim($u) : $u, [$this->identity->facebookUrl(), $this->identity->instagramUrl(), $this->text('seo.gbp_url'), ...$extra]),
            fn (?string $u) => $u !== null && $u !== '' && filter_var($u, FILTER_VALIDATE_URL) && ! preg_match('/(^|\.)(example\.(com|org|net)|test|localhost|invalid)$/i', (string) parse_url($u, PHP_URL_HOST)),
        )));
    }

    private function text(string $key): ?string
    {
        $v = $this->policy->get($key);

        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }
}
