<?php

namespace App\Domain\Site\Seo;

use App\Domain\Settings\BusinessIdentity;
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
    ) {}

    /** @return list<array<string, mixed>> AutoRental, WebSite and Organization: on every public page. */
    public function siteWide(): array
    {
        $rental = $this->business->autoRental();
        $rental['@id'] = url('/').'#business';
        $rental['areaServed'] = array_map(fn (string $n) => ['@type' => 'Place', 'name' => $n], self::AREA_SERVED);
        $rates = $this->catalog->classes()->pluck('daily_rate_cents')->filter();
        if ($rates->isNotEmpty()) {
            $rental['priceRange'] = SiteFacts::dollars((int) $rates->min()).'–'.SiteFacts::dollars((int) $rates->max()).' per day';
        }
        $office = $this->catalog->office();
        if ($office instanceof Location && $office->latitude !== null && $office->longitude !== null) {
            $rental['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => (float) $office->latitude, 'longitude' => (float) $office->longitude];
        }
        if ($same = $this->sameAs()) {
            $rental['sameAs'] = $same;
        }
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

    /** @return list<string> */
    private function sameAs(): array
    {
        return array_values(array_filter(
            [$this->identity->facebookUrl(), $this->identity->instagramUrl()],
            fn (?string $u) => $u !== null && filter_var($u, FILTER_VALIDATE_URL) && ! preg_match('/(^|\.)(example\.(com|org|net)|test|localhost|invalid)$/i', (string) parse_url($u, PHP_URL_HOST)),
        ));
    }
}
