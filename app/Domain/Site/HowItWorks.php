<?php

namespace App\Domain\Site;

use App\Domain\Settings\Policy;

/** The four steps on How it works (Figma 489:307), also the HowTo structured data. Built from the rules. */
final class HowItWorks
{
    public function __construct(private readonly Policy $policy) {}

    /** @return list<array{key: string, title: string, icon: string, text: string, points: list<array{0: string, 1: string}>}> */
    public function steps(): array
    {
        $insuranceCard = (bool) $this->policy->get('drivers.insurance_card_required');
        $prefix = (string) ($this->policy->get('numbering.booking_prefix') ?? 'DRC-');
        $airports = array_intersect(['vps', 'ecp', 'dts'], (array) ($this->policy->get('delivery.places') ?? [])) !== [];
        $depositWhen = $this->depositWhen();

        return [
            [
                'key' => 'Book', 'title' => 'Book online', 'icon' => 'calendar',
                'text' => 'Pick your dates, where to meet and a car. Add extras and drivers, then pay in full by card. Your car is held for you while you check out.',
                'points' => [['calendar', 'Dates and places'], ['car-outline', 'Choose a car'], ['plus', 'Extras and drivers'], ['card', 'Pay in full by card']],
            ],
            [
                'key' => 'Get ready', 'title' => 'Paperwork done before you arrive', 'icon' => 'license',
                'text' => 'Upload a photo of your driver’s license'.($insuranceCard ? ' and your insurance card' : '').'. Our team checks it by hand, then you sign the rental agreement online. Your '.$prefix.' booking number arrives by email.',
                'points' => [['upload', $insuranceCard ? 'License and insurance card' : 'Driver’s license photo'], ['license', 'Checked by our team'], ['sign', 'Sign the agreement online']],
            ],
            [
                'key' => 'Pick up', 'title' => 'Pick up your car',
                'icon' => $airports ? 'airport' : 'home',
                'text' => $airports
                    ? 'At our office we hand you the keys. At the airport it is self-service: once you are approved, signed and paid, we park the car and email you that you are good to go, with the lot, row and spot and where to find the keys. No photos needed.'
                    : 'When everything is approved you are good to go. Come to our office and we hand you the keys.',
                'points' => array_values(array_filter([
                    ['home', 'Office: we meet you'],
                    $airports ? ['airport', 'Airport: car and keys waiting'] : null,
                    ['shield', "Refundable deposit hold {$depositWhen}"],
                ])),
            ],
            [
                'key' => 'Return', 'title' => 'Return and go', 'icon' => 'map-pin',
                'text' => ($airports ? 'Bring the car back to the place you chose. At the airport, follow the drop-off instructions we email you, leave the keys and tap “Car dropped off” in Manage My Booking. ' : 'Bring the car back to our office. ')
                    .'Our team inspects the car, notes the fuel level (E, 1/4, 1/2, 3/4 or F) and the mileage, then releases your deposit hold.',
                'points' => [['map-pin', 'Same or another place'], ['fuel', 'Fuel checked E to F'], ['receipt', 'Receipt by email']],
            ],
        ];
    }

    public function depositWhen(): string
    {
        return match ($this->policy->get('money.deposit_timing')) {
            'at_booking' => 'when you book',
            'before_pickup' => 'shortly before pickup',
            default => 'at pickup',
        };
    }
}
