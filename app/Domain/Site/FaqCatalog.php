<?php

namespace App\Domain\Site;

use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Support\Money;

/**
 * Homepage FAQ (Figma 277:482) and the full FAQ page (Figma "FAQ · Desktop 1440"). Every answer is built from the business rules, never written
 * with a value in it: when a rule is still empty the answer asks people to call instead.
 */
final class FaqCatalog
{
    public function __construct(private Policy $policy, private BusinessIdentity $business) {}

    /** @return list<Faq> */
    public function all(): array
    {
        return [
            $this->age(),
            $this->license(),
            $this->deposit(),
            $this->insurance(),
            $this->mileage(),
            $this->fuel(),
            $this->places(),
            $this->cancel(),
        ];
    }

    /**
     * The FAQ page: every homepage question plus the rest, by topic.
     *
     * @return array<string, list<Faq>>
     */
    public function grouped(): array
    {
        return [
            'Booking & payment' => [$this->pay(), $this->debit(), $this->deposit(), $this->change(), $this->cancel(), $this->length()],
            'Drivers & documents' => [$this->age(), $this->youngDriver(), $this->license(), $this->extraDrivers(), $this->insurance(), $this->vanLicense()],
            'Pickup & return' => array_values(array_filter([
                $this->places(), $this->airportPickup(), $this->airportReturn(), $this->notice(), $this->afterHours(), $this->bring(),
            ])),
            'On the road' => [$this->mileage(), $this->fuel(), $this->late(), $this->golfCart()],
        ];
    }

    private function pay(): Faq
    {
        return new Faq(
            'How do I pay?',
            'You pay the full amount by card when you book. Payments run through Stripe, so your card details never touch our servers.',
        );
    }

    private function debit(): Faq
    {
        $q = 'Can I pay with a debit card?';
        $methods = (array) ($this->policy->get('money.payment_methods') ?? []);

        if ($methods === []) {
            return $this->pending($q);
        }

        return in_array('debit', $methods, true)
            ? new Faq($q, 'Yes. We accept debit cards as well as credit cards'.(array_intersect(['apple_pay', 'google_pay'], $methods) !== [] ? ', Apple Pay and Google Pay' : '').'. The full price is paid when you book, and the deposit is a hold on the same card.')
            : new Faq($q, 'No. Please pay with a credit card.');
    }

    private function youngDriver(): Faq
    {
        $q = 'Is there a young-driver fee?';
        $age = $this->policy->get('drivers.min_age');
        $fee = $this->policy->get('drivers.under_25_fee_cents');

        return match ($this->policy->get('drivers.under_25_rule')) {
            'surcharge' => is_int($fee) ? new Faq($q, 'Yes. Drivers under 25 pay '.Money::format($fee, true).' a day'.(is_int($age) ? ", and every driver must be at least {$age}" : '').'.') : $this->pending($q),
            'limit_classes' => new Faq($q, 'Drivers under 25 can rent some of our cars only. Call or text us and we will tell you which.'),
            'not_offered' => new Faq($q, 'No. Drivers under 25 follow the same rules and prices as everyone else.'),
            default => $this->pending($q),
        };
    }

    private function golfCart(): Faq
    {
        return $this->ownerAnswer('Can I drive the golf cart on the street?', 'site.golf_cart_rules');
    }

    private function vanLicense(): Faq
    {
        return $this->ownerAnswer('What license do I need for the passenger van?', 'site.passenger_van_license');
    }

    /** An answer the owner writes in Business details; empty or still "SAMPLE" = call or text us. */
    private function ownerAnswer(string $question, string $key): Faq
    {
        $text = $this->policy->get($key);

        return is_string($text) && trim($text) !== '' && ! str_starts_with(ltrim($text), 'SAMPLE')
            ? new Faq($question, trim($text))
            : $this->pending($question);
    }

    private function change(): Faq
    {
        return new Faq(
            'Can I change my booking?',
            'Yes. Call or text us, or use Manage My Booking. If a change costs more, the difference is paid in full when the change is saved.',
        );
    }

    private function length(): Faq
    {
        $q = 'How long can I rent?';
        $min = $this->policy->get('trip.min_days');
        $max = $this->policy->get('trip.max_days');

        if (! is_int($min) || ! is_int($max)) {
            return $this->pending($q);
        }

        return new Faq($q, $min === $max
            ? "Rentals are {$min} ".str('day')->plural($min).'.'
            : "You can rent from {$min} to {$max} days. For longer trips, call or text us.");
    }

    private function extraDrivers(): Faq
    {
        $q = 'Can someone else drive?';
        $max = $this->policy->get('drivers.max_additional_drivers');
        $fee = $this->policy->get('drivers.additional_driver_fee_cents');
        $per = $this->policy->get('drivers.additional_driver_fee_per');

        if (! is_int($max)) {
            return $this->pending($q);
        }
        if ($max === 0) {
            return new Faq($q, 'Only the main driver can drive the car.');
        }

        $answer = "Yes, you can add up to {$max} more ".str('driver')->plural($max).' while booking. Each one uploads a license and meets the same age rule.';

        if (is_int($fee)) {
            $answer .= ' Each extra driver is '.Money::format($fee).match ($per) {
                'day' => ' a day.',
                'trip' => ' for the trip.',
                default => '.',
            };
        }

        return new Faq($q, $answer);
    }

    /**
     * Airports are self-service: the car waits in airport parking, the paperwork is done online first,
     * and we email when the renter is good to go. Key spot and parking details come per booking.
     */
    private function airportPickup(): ?Faq
    {
        if ($this->airports() === []) {
            return null;
        }

        $insurance = $this->policy->get('drivers.insurance_card_required') ? ' and insurance card' : '';

        return new Faq(
            'How does airport pickup work?',
            "It is self-service. Before your trip you upload your license{$insurance}, our team approves it, you sign the rental agreement online and the booking is paid in full. We then park the car at the airport and email you that you are good to go: the lot, row and spot, the car's make, color and plate, and where to find the keys.",
        );
    }

    private function airportReturn(): ?Faq
    {
        if ($this->airports() === []) {
            return null;
        }

        return new Faq(
            'How do I return the car at the airport?',
            'Before your return we email you drop-off instructions. Park where they say, leave the keys in the agreed spot and tap "Car dropped off" in Manage My Booking. Our team then collects the car, inspects it and releases your deposit hold, less any charges under your rental agreement.',
        );
    }

    /** @return list<string> Airport codes offered (rule 15), upper case. */
    private function airports(): array
    {
        /** @var list<string> $places */
        $places = (array) ($this->policy->get('delivery.places') ?? []);

        return array_values(array_map('strtoupper', array_intersect(['vps', 'ecp', 'dts'], $places)));
    }

    private function notice(): Faq
    {
        $q = 'How much notice does delivery need?';
        $hours = $this->policy->get('delivery.notice_hours');

        return is_int($hours)
            ? new Faq($q, "Book a delivery at least {$hours} hours before pickup. Pickups at our office can be sooner.")
            : $this->pending($q);
    }

    private function afterHours(): Faq
    {
        $q = 'Can I return after hours?';
        $fee = $this->policy->get('money.after_hours_fee_cents');

        return match ($this->policy->get('trip.after_hours_returns')) {
            'not_allowed' => new Faq($q, 'Returns happen during office hours. Call or text us if your plans change.'),
            'allowed' => new Faq($q, 'Yes. Tell us when you book and we will explain how to drop off the car.'),
            'allowed_with_fee' => new Faq($q, 'Yes'.(is_int($fee) ? ', for '.Money::format($fee) : ', for a fee').'. Tell us when you book and we will explain how to drop off the car.'),
            default => $this->pending($q),
        };
    }

    private function bring(): Faq
    {
        $insurance = $this->policy->get('drivers.insurance_card_required') ? ', your insurance card' : '';

        return new Faq(
            'What do I bring to pickup?',
            "Every driver's valid license{$insurance} and the card you paid with.",
        );
    }

    private function late(): Faq
    {
        $q = 'What if I am late returning?';
        $grace = $this->policy->get('trip.late_return_grace_minutes');
        $fee = $this->policy->get('money.late_return_fee_cents');
        $per = $this->policy->get('money.late_return_fee_per');

        if (! is_int($grace) || ! is_int($fee) || ! is_string($per)) {
            return $this->pending($q);
        }

        return new Faq($q, "Call or text us. After a {$grace}-minute grace period, the late fee is ".Money::format($fee).($per === 'hour' ? ' an hour.' : ' a day.'));
    }

    private function age(): Faq
    {
        $q = 'How old do I need to be to rent?';
        $age = $this->policy->get('drivers.min_age');

        return $age ? new Faq($q, "Every driver must be at least {$age} years old and show a valid driver's license.") : $this->pending($q);
    }

    private function license(): Faq
    {
        $insurance = $this->policy->get('drivers.insurance_card_required')
            ? ' You also upload your insurance card.'
            : '';

        return new Faq(
            'What license do I need?',
            "A valid driver's license for every driver. You upload a photo while booking and our team checks it by hand before pickup.{$insurance}",
        );
    }

    private function deposit(): Faq
    {
        $q = 'Is there a security deposit?';
        $cents = $this->policy->get('money.deposit_default_cents');

        if (! is_int($cents)) {
            return $this->pending($q);
        }

        $when = match ($this->policy->get('money.deposit_timing')) {
            'at_booking' => 'when you book',
            'before_pickup' => 'shortly before pickup',
            default => 'at pickup',
        };

        return new Faq($q, 'A refundable hold of '.Money::format($cents)." is placed on your card {$when}. It is released after the car is returned and checked.");
    }

    private function insurance(): Faq
    {
        return $this->ownerAnswer('What about insurance?', 'insurance.wording');
    }

    private function mileage(): Faq
    {
        $q = 'Is mileage limited?';
        $miles = $this->policy->get('trip.mileage_allowance_miles');
        $per = $this->policy->get('trip.mileage_allowance_per');
        $over = $this->policy->get('money.mileage_overage_cents');

        if (! is_int($miles) || ! is_string($per) || ! is_int($over)) {
            return $this->pending($q);
        }

        $perLabel = strtolower((string) (PolicyCatalog::field('trip.mileage_allowance_per')->options[$per] ?? ''));

        return new Faq($q, number_format($miles).' miles are included '.trim($perLabel).'. Each extra mile is '.Money::format($over).'.');
    }

    private function fuel(): Faq
    {
        $q = 'What is the fuel policy?';
        $rule = $this->policy->get('trip.fuel_rule');

        if (! is_string($rule)) {
            return $this->pending($q);
        }

        $answer = $rule === 'full_to_full'
            ? 'Pick the car up full and bring it back full.'
            : 'Bring the car back at the same fuel level you picked it up at.';

        $charge = $this->policy->get('money.refuel_charge_cents');
        $per = $this->policy->get('money.refuel_charge_per');

        if (is_int($charge) && is_string($per)) {
            $answer .= ' If not, refueling is '.Money::format($charge).match ($per) {
                'gallon' => ' per gallon.',
                'eighth' => ' per 1/8 of a tank.',
                default => '.',
            };
        }

        return new Faq($q, $answer);
    }

    private function places(): Faq
    {
        /** @var list<string> $places */
        $places = (array) ($this->policy->get('delivery.places') ?? []);
        $airports = $this->airports();

        $parts = [];
        if (in_array('office', $places, true)) {
            $parts[] = 'free at our office, '.$this->business->addressOneLine();
        }
        if ($airports !== []) {
            $parts[] = 'self-service at '.self::list($airports).(count($airports) > 1 ? ' airports' : ' airport');
        }
        if (in_array('custom', $places, true)) {
            $parts[] = 'at a spot you choose in our area';
        }

        $answer = $parts === []
            ? 'Call or text us to plan your pickup.'
            : ucfirst(self::list($parts, 'or')).'. Pickup and return places can differ.';

        return new Faq('Where can I pick up and return?', $answer);
    }

    private function cancel(): Faq
    {
        $q = 'Can I cancel?';
        $hours = $this->policy->get('booking.free_cancellation_hours');

        if (! is_int($hours)) {
            return $this->pending($q);
        }

        $answer = "Yes. Cancel for free up to {$hours} hours before pickup in Manage My Booking.";
        $late = $this->policy->get('booking.late_cancellation_refund_bps');

        if (is_int($late)) {
            $answer .= ' After that you get '.rtrim(rtrim(number_format($late / 100, 2), '0'), '.').'% back.';
        }

        return new Faq($q, $answer);
    }

    private function pending(string $question): Faq
    {
        $phone = $this->business->phone();

        return new Faq($question, 'Call or text us and we will confirm'.($phone ? " at {$phone}" : '').'.', pending: true);
    }

    /** @param list<string> $items */
    private static function list(array $items, string $and = 'and'): string
    {
        if (count($items) < 2) {
            return $items[0] ?? '';
        }

        $last = array_pop($items);

        return implode(', ', $items)." {$and} {$last}";
    }
}
