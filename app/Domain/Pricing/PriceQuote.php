<?php

namespace App\Domain\Pricing;

use App\Domain\Delivery\DeliveryFeeCalculator;
use App\Domain\Delivery\Place;
use App\Domain\Reservations\BusinessCalendar;
use App\Domain\Reservations\TripRequest;
use App\Domain\Settings\Policy;
use App\Models\Addon;

/**
 * The one price calculator for the website, admin and PDFs (spec §architecture).
 * Every amount comes from the class, the extra or a rule. Nothing is guessed: a missing price is
 * listed in Quote::$missing and the trip cannot be sold until the owner sets it.
 */
class PriceQuote
{
    public function __construct(
        private Policy $policy,
        private DeliveryFeeCalculator $delivery,
        private BusinessCalendar $calendar,
    ) {}

    public function for(TripRequest $trip): Quote
    {
        $days = $trip->days();
        $lines = [];
        $missing = [];

        $lines[] = $this->rental($trip, $days);

        if ($trip->addons !== []) {
            $model = $this->policy->get('booking.addon_pricing');
            if ($model === null) {
                $missing[] = 'How extras are priced (rule 14)';
            }
            foreach (Addon::query()->whereIn('id', array_keys($trip->addons))->orderBy('sort')->get() as $addon) {
                $line = $this->addon($addon, $trip->addons[$addon->id], $days, is_string($model) ? $model : null);
                $line === null ? $missing[] = "{$addon->name} price" : $lines[] = $line;
            }
        }

        foreach ([[$trip->pickupPlace, 'delivery'], [$trip->returnPlace, 'collection']] as [$place, $direction]) {
            /** @var Place $place */
            if ($place->isOffice()) {
                continue;
            }
            $fee = $this->delivery->fee($place, $direction);
            if ($fee->cents === null) {
                $missing[] = (string) $fee->missing;
            } elseif ($fee->cents > 0) {
                $lines[] = new QuoteLine($direction, $fee->label, 1, $fee->cents, $fee->cents);
            }
        }

        if ($this->calendar->hasHours() && ! $this->calendar->isOpenAt($trip->returnAt)
            && $this->policy->get('trip.after_hours_returns') === 'allowed_with_fee') {
            $this->perUnit($lines, $missing, 'after_hours', 'After-hours return', 'money.after_hours_fee_cents', 1, 'After-hours fee (rule 16)');
        }

        if ($trip->under25 && $this->policy->get('drivers.under_25_rule') === 'surcharge') {
            $this->perUnit($lines, $missing, 'underage', 'Young-driver fee', 'drivers.under_25_fee_cents', $days, 'Young-driver fee (rule 2)');
        }

        if ($trip->additionalDrivers > 0) {
            $times = $this->policy->get('drivers.additional_driver_fee_per') === 'trip' ? 1 : $days;
            $this->perUnit($lines, $missing, 'additional_driver', 'Additional driver', 'drivers.additional_driver_fee_cents', $times * $trip->additionalDrivers, 'Additional driver fee (rule 20)');
        }

        $surcharge = $this->policy->get('money.fl_rental_surcharge_cents_per_day');
        if (is_int($surcharge) && $surcharge > 0) {
            $lines[] = new QuoteLine('surcharge', 'Florida rental car surcharge', $days, $surcharge, $days * $surcharge);
        }

        $licenseFee = $this->policy->get('money.vehicle_license_fee_cents');
        if (is_int($licenseFee) && $licenseFee > 0) {
            $times = $this->policy->get('money.vehicle_license_fee_per') === 'trip' ? 1 : $days;
            $lines[] = new QuoteLine('license_fee', 'Vehicle license recovery fee', $times, $licenseFee, $times * $licenseFee);
        }

        $subtotal = array_sum(array_map(fn (QuoteLine $l) => $l->amountCents, $lines));
        $taxable = array_sum(array_map(fn (QuoteLine $l) => $l->taxable ? $l->amountCents : 0, $lines));

        $bps = $this->policy->get('money.sales_tax_bps');
        $tax = 0;
        if (! is_int($bps)) {
            $missing[] = 'Sales tax (rule 27)';
        } else {
            $tax = (int) round($taxable * $bps / 10000);
            $lines[] = new QuoteLine('tax', sprintf('Sales tax %s%%', rtrim(rtrim(number_format($bps / 100, 2), '0'), '.')), 1, $tax, $tax, false);
        }

        return new Quote($days, $lines, $missing, $subtotal, $tax, $subtotal + $tax);
    }

    /** The rental line alone (no delivery, extras or taxes): what the vehicle cards show. */
    public function rentalLine(TripRequest $trip): QuoteLine
    {
        return $this->rental($trip, $trip->days());
    }

    private function rental(TripRequest $trip, int $days): QuoteLine
    {
        $daily = $trip->class->daily_rate_cents;
        $weekly = $trip->class->weekly_rate_cents;
        $amount = $days * $daily;
        if ($weekly !== null && $days >= 7) {
            $amount = min($amount, intdiv($days, 7) * $weekly + ($days % 7) * $daily);
        }

        return new QuoteLine('rental', $trip->class->displayName(), $days, $daily, $amount);
    }

    private function addon(Addon $addon, int $qty, int $days, ?string $model): ?QuoteLine
    {
        if ($addon->price_cents === null) {
            return null;
        }
        $price = $addon->price_cents;

        $amount = match ($model) {
            'per_trip' => $qty * $price,
            'per_day_capped' => $addon->max_charge_cents !== null ? min($qty * $price * $days, $qty * $addon->max_charge_cents) : $qty * $price * $days,
            default => $qty * $price * $days,
        };

        return new QuoteLine('addon', $addon->name, $qty, $price, $amount, $addon->taxable);
    }

    /**
     * @param  list<QuoteLine>  $lines
     * @param  list<string>  $missing
     */
    private function perUnit(array &$lines, array &$missing, string $kind, string $label, string $key, int $times, string $missingLabel): void
    {
        $cents = $this->policy->get($key);
        if (! is_int($cents)) {
            $missing[] = $missingLabel;

            return;
        }
        $lines[] = new QuoteLine($kind, $label, $times, $cents, $times * $cents);
    }
}
