<?php

namespace App\Domain\Site\Seo;

use App\Domain\Delivery\DeliveryFeeCalculator;
use App\Domain\Delivery\LocationType;
use App\Domain\Fleet\VehicleStatus;
use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Site\SiteCatalog;
use App\Models\Addon;
use App\Models\BusinessHour;
use App\Models\DeliveryZone;
use App\Models\Location;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\Money;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Plain, quotable sentences about the business for the landing pages and llms.txt (Google, AI assistants).
 * Every sentence is built from the settings and the fleet; a fact that is not set yet returns null and is
 * left out, never guessed. Texts still marked "SAMPLE:" count as not set.
 */
final class SiteFacts
{
    private const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public function __construct(
        private readonly Policy $policy,
        private readonly BusinessIdentity $business,
        private readonly SiteCatalog $catalog,
        private readonly DeliveryFeeCalculator $fees,
    ) {}

    public function name(): string
    {
        return $this->business->name();
    }

    public function address(): string
    {
        return $this->business->addressOneLine();
    }

    /** "$79" */
    public static function dollars(?int $cents): ?string
    {
        return Money::format($cents, whole: true);
    }

    /** @param  Collection<int, VehicleClass>  $classes */
    public function fromPrice(Collection $classes): ?string
    {
        $min = $classes->pluck('daily_rate_cents')->filter()->min();

        return $min ? self::dollars((int) $min) : null;
    }

    /**
     * "From" price for the website (owner, Dec 10): the cheapest of these classes that has a car in the fleet.
     * Cars out on a trip, being cleaned or serviced count; retired and out-of-service cars do not.
     *
     * @param  Collection<int, VehicleClass>  $classes
     */
    public function fromPriceInStock(Collection $classes): ?string
    {
        $inStock = Vehicle::query()
            ->whereIn('vehicle_class_id', $classes->pluck('id'))
            ->whereNotIn('status', [VehicleStatus::Retired, VehicleStatus::OutOfService])
            ->distinct()
            ->pluck('vehicle_class_id')
            ->all();

        return $this->fromPrice($classes->whereIn('id', $inStock));
    }

    /** "Destin Rent A Car is a car rental company at 80 Seascape Dr, Miramar Beach, FL 32550, serving Destin, Miramar Beach and 30A." */
    public function who(): string
    {
        return "{$this->name()} is a car rental company at {$this->address()}, serving Destin, Miramar Beach and 30A on Florida's Emerald Coast.";
    }

    public function contact(): ?string
    {
        $phone = $this->business->phone();
        $email = $this->business->email();
        if (! $phone && ! $email) {
            return null;
        }

        return 'Call or text '.collect([$phone ? "{$phone}" : null, $email ? "email {$email}" : null])->filter()->join(', or ').'.';
    }

    /** "Open Monday to Saturday 8:00 AM–6:00 PM." from Business hours. */
    public function hours(): ?string
    {
        $rows = BusinessHour::query()->orderBy('weekday')->get();
        if ($rows->isEmpty()) {
            return null;
        }
        $parts = $rows->map(fn (BusinessHour $h) => self::DAYS[$h->weekday].' '.($h->is_closed || ! $h->opens_at
            ? 'closed'
            : date('g:i A', strtotime((string) $h->opens_at)).'–'.date('g:i A', strtotime((string) $h->closes_at))));

        return 'Office hours: '.$parts->join(', ').'.';
    }

    /** @return list<array{0: string, 1: string}> [day, "8:00 AM–6:00 PM" or "Closed"] for the contact page. */
    public function hoursTable(): array
    {
        return BusinessHour::query()->orderBy('weekday')->get()->map(fn (BusinessHour $h) => [self::DAYS[$h->weekday], $h->is_closed || ! $h->opens_at
            ? 'Closed'
            : date('g:i A', strtotime((string) $h->opens_at)).'–'.date('g:i A', strtotime((string) $h->closes_at))])->values()->all();
    }

    /** One sentence per way to get the car: office, each airport, address delivery. */
    public function pickupOptions(): string
    {
        $parts = [];
        if ($office = $this->catalog->office()) {
            $parts[] = "pickup and return at our office, {$this->address()}, are free";
        }
        $airports = $this->airports()->map(fn (Location $l) => strtoupper((string) $l->code).($this->feeEachWay($l) ? " ({$this->feeEachWay($l)} each way)" : ''));
        if ($airports->isNotEmpty()) {
            $parts[] = 'we deliver to '.$airports->join(', ', ' and ').' '.str('airport')->plural($airports->count());
        }
        if ($this->catalog->offersCustomPlace()) {
            $parts[] = 'we bring the car to a hotel, home or rental in our area for a fee set by distance';
        }

        return $parts === [] ? 'Call or text us to plan your pickup.' : ucfirst(collect($parts)->join('; ', '; and ')).'.';
    }

    /** @return Collection<int, Location> */
    public function airports(): Collection
    {
        return $this->catalog->locations()->filter(fn (Location $l) => $l->type === LocationType::Airport)->values();
    }

    public function feeEachWay(Location $location): ?string
    {
        $cents = $location->deliveryFeeCents();

        return $cents === 0 ? 'free' : self::dollars($cents);
    }

    /**
     * Public wording for airport pickup (owner, Dec 10): a team member gives you the keys. The parking spot,
     * the key place and the handoff email are never mentioned on a public page or in llms.txt.
     */
    public function airportHandoff(Location $airport): string
    {
        return 'When you land, one of our team gives you the keys.';
    }

    public function airportDropoff(Location $airport): ?string
    {
        // The drop-off place itself is private (it is in the renter's email), so only say how it works.
        return $this->text("delivery.{$airport->code}_dropoff")
            ? 'Drop-off: bring the car back to the airport spot from your email, then tap "Car dropped off" in Manage My Booking.'
            : null;
    }

    public function airportAfterHours(): ?string
    {
        return match ($this->policy->get('trip.airport_after_hours_returns')) {
            'allowed' => 'After-hours returns at the airport are fine: nobody needs to meet you.',
            'not_allowed' => 'Airport returns happen during our hours.',
            default => null,
        };
    }

    public function airportDeposit(): ?string
    {
        $deposit = self::dollars($this->int('money.deposit_default_cents'));
        if (! $deposit) {
            return null;
        }

        return match ($this->policy->get('money.airport_deposit_timing')) {
            'at_booking' => "For airport pickups the {$deposit} refundable deposit hold is placed when you book.",
            'before_pickup' => "For airport pickups the {$deposit} refundable deposit hold is placed ".($this->int('money.airport_deposit_hours_before') ?? 24).' hours before pickup, because nobody is at a counter.',
            default => null,
        };
    }

    /**
     * Delivery to a ZIP, priced by its ring.
     *
     * @return array{zone: DeliveryZone, fee: ?string, back: ?string}|null
     */
    public function areaFee(string $zip): ?array
    {
        try {
            $zone = $this->fees->zoneFor($zip);
        } catch (Throwable) {
            return null;
        }

        return ['zone' => $zone, 'fee' => self::dollars($zone->delivery_fee_cents), 'back' => self::dollars($zone->collection_fee_cents)];
    }

    /** @return Collection<int, DeliveryZone> */
    public function zones(): Collection
    {
        return DeliveryZone::query()->where('is_active', true)->orderBy('min_miles')->get();
    }

    public function deliveryNotice(): ?string
    {
        $hours = $this->int('delivery.notice_hours');
        $window = $this->text('delivery.hours');

        return collect([
            $hours ? "Book delivery at least {$hours} hours before pickup." : null,
            $window ? "We deliver {$window}." : null,
        ])->filter()->join(' ') ?: null;
    }

    public function customHandoff(): ?string
    {
        if (! $this->catalog->offersCustomPlace()) {
            return null;
        }

        return match ($this->policy->get('delivery.custom_self_service')) {
            'self_service' => 'Address delivery is self-service, like the airports: the car is parked at your address and we email you how to get the keys.',
            'meet' => 'Someone from our team meets you at your address with the car.',
            default => null,
        };
    }

    public function age(): ?string
    {
        $age = $this->int('drivers.min_age');
        if (! $age) {
            return null;
        }
        $fee = self::dollars($this->int('drivers.under_25_fee_cents'));

        return "Every driver must be at least {$age} years old with a valid driver's license."
            .match ($this->policy->get('drivers.under_25_rule')) {
                'surcharge' => $fee && $age < 25 ? " Drivers under 25 pay a young-driver fee of {$fee} a day." : '',
                'limit_classes' => $age < 25 ? ' Drivers under 25 can rent some of our cars only.' : '',
                default => '',
            };
    }

    public function license(): string
    {
        return 'Each driver uploads a photo of their license while booking, and our team checks it by hand before pickup.'
            .($this->policy->get('drivers.insurance_card_required') ? ' You also upload your insurance card.' : '');
    }

    public function extraDrivers(): ?string
    {
        $max = $this->int('drivers.max_additional_drivers');
        if ($max === null) {
            return null;
        }
        if ($max === 0) {
            return 'Only the main driver can drive.';
        }
        $fee = self::dollars($this->int('drivers.additional_driver_fee_cents'));
        $per = $this->policy->get('drivers.additional_driver_fee_per') === 'trip' ? ' for the trip' : ' a day';

        return "You can add up to {$max} more ".str('driver')->plural($max).($fee ? " for {$fee}{$per} each" : '').'.';
    }

    public function insurance(): ?string
    {
        return $this->text('insurance.wording');
    }

    public function payment(): string
    {
        $labels = PolicyCatalog::field('money.payment_methods')->options;
        $methods = collect((array) ($this->policy->get('money.payment_methods') ?? []))->map(fn ($m) => $labels[$m] ?? null)->filter()->values();
        $accepted = $methods->isEmpty() ? 'by card' : 'with '.self::lowerFirstWords($methods)->join(', ', ' or ');

        return "You pay the full price {$accepted} when you book. There are no partial payments and no pay-at-the-counter.";
    }

    public function deposit(): ?string
    {
        $deposit = self::dollars($this->int('money.deposit_default_cents'));
        if (! $deposit) {
            return null;
        }
        $when = match ($this->policy->get('money.deposit_timing')) {
            'at_booking' => 'when you book',
            'before_pickup' => ($this->int('money.deposit_hours_before') ?? 24).' hours before pickup',
            default => 'at pickup',
        };

        return "A refundable {$deposit} deposit hold is placed on your card {$when} and released after the car is returned and checked.";
    }

    public function taxes(): ?string
    {
        $tax = $this->int('money.sales_tax_bps');
        $surcharge = self::dollars($this->int('money.fl_rental_surcharge_cents_per_day'));
        $vlf = self::dollars($this->int('money.vehicle_license_fee_cents'));
        $parts = array_filter([
            $tax ? rtrim(rtrim(number_format($tax / 100, 2), '0'), '.').'% Florida sales tax' : null,
            $surcharge ? "the Florida rental car surcharge of {$surcharge} a day" : null,
            $vlf ? "a Vehicle License Recovery Fee of {$vlf} ".($this->policy->get('money.vehicle_license_fee_per') === 'rental' ? 'per rental' : 'a day') : null,
        ]);

        return $parts === [] ? null : 'Prices add '.collect($parts)->join(', ', ' and ').'. Every fee is shown line by line before you pay.';
    }

    public function mileage(): ?string
    {
        $miles = $this->int('trip.mileage_allowance_miles');
        $over = self::dollars($this->int('money.mileage_overage_cents'));
        if (! $miles) {
            return null;
        }
        $per = $this->policy->get('trip.mileage_allowance_per') === 'day' ? ' a day' : ' for the trip';

        return number_format($miles)." miles are included{$per}".($over ? "; each extra mile is {$over}" : '').'.';
    }

    public function fuel(): ?string
    {
        $rule = $this->policy->get('trip.fuel_rule');
        if (! is_string($rule)) {
            return null;
        }
        $charge = self::dollars($this->int('money.refuel_charge_cents'));

        return ($rule === 'full_to_full' ? 'Pick the car up full and bring it back full.' : 'Bring the car back at the fuel level you picked it up at.')
            .($charge ? " Otherwise refueling is {$charge}".match ($this->policy->get('money.refuel_charge_per')) {
                'gallon' => ' a gallon', 'eighth' => ' per 1/8 tank', default => '',
            }.'.' : '');
    }

    public function cancellation(): ?string
    {
        $hours = $this->int('booking.free_cancellation_hours');
        if ($hours === null) {
            return null;
        }
        $late = $this->int('booking.late_cancellation_refund_bps');

        return "Cancel for free up to {$hours} hours before pickup in Manage My Booking"
            .($late !== null ? '; after that you get '.rtrim(rtrim(number_format($late / 100, 2), '0'), '.').'% back' : '').'.';
    }

    public function rentalLength(): ?string
    {
        $min = $this->int('trip.min_days');
        $max = $this->int('trip.max_days');

        return $min && $max ? "Rentals run from {$min} to {$max} days." : null;
    }

    public function afterHours(): ?string
    {
        $fee = self::dollars($this->int('money.after_hours_fee_cents'));

        return match ($this->policy->get('trip.after_hours_returns')) {
            'allowed' => 'After-hours returns are allowed; we explain how to drop off when you book.',
            'allowed_with_fee' => 'After-hours returns are allowed'.($fee ? " for {$fee}" : ' for a fee').'; we explain how to drop off when you book.',
            'not_allowed' => 'Returns happen during office hours.',
            default => null,
        };
    }

    public function lateReturn(): ?string
    {
        $grace = $this->int('trip.late_return_grace_minutes');
        $fee = self::dollars($this->int('money.late_return_fee_cents'));
        if ($grace === null || ! $fee) {
            return null;
        }

        return "After a {$grace}-minute grace period, a late return costs {$fee} ".($this->policy->get('money.late_return_fee_per') === 'day' ? 'a day' : 'an hour').'.';
    }

    public function notAllowed(): ?string
    {
        $labels = PolicyCatalog::field('trip.prohibited_uses')->options;
        $uses = collect((array) ($this->policy->get('trip.prohibited_uses') ?? []))->map(fn ($u) => $labels[$u] ?? null)->filter()->values();

        return $uses->isEmpty() ? null : 'Not allowed: '.self::lowerFirstWords($uses)->join(', ', ' or ').'.';
    }

    /** "Extras: child seat $12, beach chairs $10 … a day." */
    public function extras(): ?string
    {
        $addons = Addon::query()->where('is_active', true)->whereNotNull('price_cents')->orderBy('sort')->get();
        if ($addons->isEmpty()) {
            return null;
        }
        $per = $this->policy->get('booking.addon_pricing') === 'per_rental' ? 'per rental' : 'a day';

        return 'Extras you can add: '.$addons->map(fn (Addon $a) => strtolower((string) $a->name).' '.self::dollars($a->price_cents))->join(', ', ' and ')." {$per}.";
    }

    /** Plain text for an optional website answer (golf cart street rules, van license), or null. */
    public function answer(string $key): ?string
    {
        return $this->text($key);
    }

    public function text(string $key): ?string
    {
        $v = $this->policy->get($key);
        if (! is_string($v) || trim($v) === '' || str_starts_with(ltrim($v), 'SAMPLE')) {
            return null;
        }

        return trim($v);
    }

    public function int(string $key): ?int
    {
        $v = $this->policy->get($key);

        return is_int($v) ? $v : null;
    }

    /**
     * @template T of string
     *
     * @param  Collection<int, T>  $items
     * @return Collection<int, string>
     */
    private static function lowerFirstWords(Collection $items): Collection
    {
        return $items->map(fn (string $s) => preg_match('/^(Apple|Google)\b/', $s) ? $s : lcfirst($s));
    }
}
