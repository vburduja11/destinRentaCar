<?php

namespace App\Domain\Site;

use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use App\Models\BusinessHour;

/** Spec §4.1 (QA BUG-10): schema.org AutoRental for the homepage, from Business details and Business hours only. */
final class BusinessSchema
{
    private const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public function __construct(private readonly BusinessIdentity $identity, private readonly Policy $policy) {}

    /** @return array<string, mixed> */
    public function autoRental(): array
    {
        $hours = BusinessHour::query()->where('is_closed', false)->whereNotNull('opens_at')->whereNotNull('closes_at')->orderBy('weekday')->get()
            ->map(fn (BusinessHour $h) => [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => 'https://schema.org/'.self::DAYS[$h->weekday],
                'opens' => substr((string) $h->opens_at, 0, 5),
                'closes' => substr((string) $h->closes_at, 0, 5),
            ])->values()->all();

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'AutoRental',
            'name' => $this->identity->name(),
            'url' => url('/'),
            'logo' => asset('images/logo-mark.svg'),
            'image' => asset('images/site/hero-mustang.webp'),
            'telephone' => $this->identity->phoneE164(),
            'email' => $this->identity->email(),
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $this->text('business.address_line1'),
                'addressLocality' => $this->text('business.city'),
                'addressRegion' => $this->text('business.state'),
                'postalCode' => $this->text('business.zip'),
                'addressCountry' => 'US',
            ]),
            'areaServed' => 'Destin, Miramar Beach and 30A, Florida',
            'openingHoursSpecification' => $hours,
        ], fn ($v) => $v !== null && $v !== [] && $v !== '');
    }

    private function text(string $key): ?string
    {
        $v = $this->policy->get($key);

        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }
}
