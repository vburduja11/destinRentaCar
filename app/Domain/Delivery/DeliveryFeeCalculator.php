<?php

namespace App\Domain\Delivery;

use App\Domain\Settings\Policy;
use App\Models\DeliveryZone;
use App\Models\DeliveryZoneZip;
use App\Models\Location;
use App\Models\ZipCode;
use Illuminate\Validation\ValidationException;

/**
 * Delivery (at pickup) and collection (at return) fees (rule 15, Notion I2):
 * office free; airports flat (own fee, else the rule 15 airport fee); addresses by ring around the office,
 * unless staff forced the ZIP into a ring. Florida only.
 */
class DeliveryFeeCalculator
{
    public function __construct(private Policy $policy) {}

    /** @param 'delivery'|'collection' $direction */
    public function fee(Place $place, string $direction): DeliveryFee
    {
        $what = $direction === 'delivery' ? 'Delivery' : 'Collection';

        if ($place->location !== null) {
            return $this->forLocation($place->location, $direction, $what);
        }

        $zone = $this->zoneFor((string) $place->zip);
        $cents = $direction === 'delivery' ? $zone->delivery_fee_cents : $zone->collection_fee_cents;

        return new DeliveryFee($cents, "{$what} · {$zone->name}", $cents === null ? "{$what} fee for {$zone->name}" : null);
    }

    public function zoneFor(string $zip): DeliveryZone
    {
        $zipCode = preg_match('/^\d{5}$/', $zip) ? ZipCode::find($zip) : null;
        if ($zipCode === null) {
            throw ValidationException::withMessages(['place' => "We only deliver in Florida. {$zip} is not a Florida ZIP code."]);
        }

        $forced = DeliveryZoneZip::with('zone')->firstWhere('zip', $zip)?->zone;
        if ($forced !== null && $forced->is_active) {
            return $forced;
        }

        $miles = $this->milesFromOffice((float) $zipCode->latitude, (float) $zipCode->longitude);
        $zone = DeliveryZone::query()->where('is_active', true)
            ->where('min_miles', '<=', $miles)->where('max_miles', '>', $miles)
            ->orderBy('min_miles')->first();

        return $zone ?? throw ValidationException::withMessages([
            'place' => sprintf('Call for a quote: %s is %d miles from our office, outside our set delivery areas.', $zip, (int) round($miles)),
        ]);
    }

    private function forLocation(Location $location, string $direction, string $what): DeliveryFee
    {
        if ($location->fee_type === LocationFeeType::Free) {
            return new DeliveryFee(0, "{$what} · {$location->name}");
        }

        $own = $direction === 'delivery' ? $location->delivery_fee_cents : $location->collection_fee_cents;
        $rule = $this->policy->get('delivery.airport_fee_cents');
        $cents = $own ?? (is_int($rule) ? $rule : null);

        return new DeliveryFee(
            $location->fee_type === LocationFeeType::Flat ? $cents : null,
            "{$what} · {$location->name}",
            $location->fee_type === LocationFeeType::Flat && $cents !== null ? null : "{$what} fee for {$location->name}",
        );
    }

    private function milesFromOffice(float $lat, float $lng): float
    {
        $office = Location::query()->where('type', LocationType::Office->value)->orderBy('sort')->first();
        if ($office?->latitude !== null && $office->longitude !== null) {
            return self::haversineMiles((float) $office->latitude, (float) $office->longitude, $lat, $lng);
        }

        $zip = ZipCode::find($office->zip ?? '32550')
            ?? throw new \RuntimeException('The office has no location: import the Florida ZIP codes (places:import-zips).');

        return self::haversineMiles((float) $zip->latitude, (float) $zip->longitude, $lat, $lng);
    }

    public static function haversineMiles(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 3958.8;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1.0, sqrt($h)));
    }
}
