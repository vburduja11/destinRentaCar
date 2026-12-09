<?php

namespace App\Domain\Site;

use App\Domain\Delivery\LocationType;
use App\Domain\Fleet\VehicleCategory;
use App\Domain\Settings\Policy;
use App\Models\Location;
use App\Models\VehicleClass;
use Illuminate\Support\Collection;

/** What the website shows: cars and places that are switched on, in a stable order. */
final class SiteCatalog
{
    public function __construct(private Policy $policy) {}

    /** @return Collection<int, VehicleClass> Active classes shown online, cheapest first. */
    public function classes(): Collection
    {
        return VehicleClass::query()
            ->where('is_active', true)
            ->where('shown_online', true)
            ->orderBy('daily_rate_cents')
            ->orderBy('name')
            ->get();
    }

    /** @return list<VehicleCategory> Types the online fleet has, in chip order. */
    public function categories(): array
    {
        $present = $this->classes()->pluck('category')->map(fn (VehicleCategory $c) => $c->value)->unique();

        return array_values(array_filter(VehicleCategory::cases(), fn (VehicleCategory $c) => $present->contains($c->value)));
    }

    /** @return list<string> Rule 15 places offered: office, vps, ecp, dts, custom. */
    public function placeCodes(): array
    {
        return array_values((array) ($this->policy->get('delivery.places') ?? []));
    }

    /** @return Collection<int, Location> Office first, then airports, limited to rule 15. */
    public function locations(): Collection
    {
        $codes = $this->placeCodes();

        return Location::query()
            ->where('is_active', true)
            ->get()
            ->filter(fn (Location $l) => in_array((string) $l->code, $codes, true))
            ->sortBy(fn (Location $l) => [$l->type === LocationType::Office ? 0 : 1, array_search($l->code, $codes, true)])
            ->values();
    }

    public function offersCustomPlace(): bool
    {
        return in_array('custom', $this->placeCodes(), true);
    }

    /**
     * Pickup and return choices for the search bar, sheets and the Places section.
     *
     * @return list<array{code: string, title: string, subtitle: string, label: string, free: bool, icon: string}>
     */
    public function placeOptions(): array
    {
        $options = $this->locations()->map(fn (Location $l) => [
            'code' => (string) $l->code,
            'title' => $l->siteTitle(),
            'subtitle' => $l->siteSubtitle(),
            'label' => $l->siteTitle().($l->deliveryFeeCents() === 0 ? ' (free)' : ''),
            'free' => $l->deliveryFeeCents() === 0,
            'icon' => $l->type === LocationType::Office ? 'home' : 'airport',
        ])->all();

        if ($this->offersCustomPlace()) {
            $options[] = [
                'code' => 'custom',
                'title' => 'Custom location',
                'subtitle' => 'Your hotel, home or rental in our area',
                'label' => 'A spot you choose',
                'free' => false,
                'icon' => 'map-pin',
            ];
        }

        return array_values($options);
    }

    public function office(): ?Location
    {
        return $this->locations()->first(fn (Location $l) => $l->type === LocationType::Office);
    }
}
