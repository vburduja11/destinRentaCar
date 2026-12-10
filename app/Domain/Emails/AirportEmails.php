<?php

namespace App\Domain\Emails;

use App\Domain\Documents\DocumentFacts;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use App\Filament\Pages\ReservationWorkspace;
use App\Models\AirportHandoff;
use App\Models\Reservation;
use App\Support\LocalTime;
use App\Support\Money;

/**
 * Airport self-service emails (spec §15, Figma C13 503:1115, C14 503:1206, S06 503:1284).
 * C13 is a warm welcome to the area (owner, Dec 9) in place of the Figma "Good to go" wording.
 */
final class AirportEmails
{
    public function __construct(private readonly BusinessIdentity $business, private readonly Policy $policy) {}

    /** @param array<string, mixed> $ctx */
    public function build(EmailKind $kind, Reservation $r, DocumentFacts $f, array $ctx): EmailMessage
    {
        $no = '#'.$r->number;
        $handoff = $ctx['handoff'] ?? AirportHandoff::query()->firstWhere('reservation_id', $r->id);
        $handoff = $handoff instanceof AirportHandoff ? $handoff : null;
        $manage = route('booking.manage', ['number' => $r->number]);
        $car = $r->vehicle;
        $first = str((string) $r->customer?->name)->before(' ')->toString();

        return match ($kind) {
            EmailKind::GoodToGo => $this->welcome($r, $f, $handoff, $manage, $first),
            EmailKind::AirportDropOff => $this->dropOff($r, $f, $handoff, $manage),
            EmailKind::StaffReadyToDeliver => new EmailMessage(
                subject: 'Ready to deliver: '.$no.' to '.$this->code($r, 'pickup'),
                eyebrow: 'Airport delivery', heading: 'Deliver '.$no.' to '.$this->code($r, 'pickup'),
                intro: 'License approved, agreement signed, paid in full. Park the car, then record the spot, keys and code. The customer gets the welcome email as soon as you save.',
                rows: [
                    ['Customer', (string) $r->customer?->name],
                    ['Car', $f->car()],
                    ['Pickup', $this->code($r, 'pickup').' · '.LocalTime::format($r->pickup_at, 'D, M j · g:i A')],
                    ['Deposit hold', $f->depositAmount() !== null ? Money::format($f->depositAmount()) : 'Set at pickup'],
                ],
                buttonLabel: 'Record parking & keys', buttonUrl: ReservationWorkspace::getUrl(['number' => $r->number, 'tab' => 'delivery']),
                pill: 'Ready to deliver', tone: 'brand',
            ),
            default => throw new \LogicException('Not an airport email: '.$kind->value),
        };
    }

    private function welcome(Reservation $r, DocumentFacts $f, ?AirportHandoff $h, string $manage, string $first): EmailMessage
    {
        $car = $r->vehicle;
        $color = $h?->color ? mb_strtolower($h->color).' ' : '';
        $class = $r->vehicleClass->displayName();
        $model = str($class)->before(' or Similar')->toString();
        $plate = $car?->plate !== null ? ', plate '.$car->plate_state.' '.$car->plate : '';
        $keys = [['Where', (string) $h?->key_spot]];
        if ($h?->key_code) {
            $keys[] = ['Code', $h->key_code.' · shown only in this email and your booking'];
        }

        return new EmailMessage(
            subject: 'Welcome to Destin! Your car is waiting at '.$this->code($r, 'pickup').' (#'.$r->number.')',
            eyebrow: 'Welcome to the Emerald Coast',
            heading: 'Enjoy your vacation'.($first !== '' ? ', '.$first : '').'!',
            intro: 'We are so glad you are here. Your license is approved, your agreement is signed and your booking is paid, so the car is parked and waiting for you. Find it with the details below, then head for the beach.',
            sections: [
                ['Where the car is', [['Airport', $this->airport($r, 'pickup')], ['Parking', (string) $h?->parking]]],
                ['Your car', array_values(array_filter([
                    ['Car', $class], $h?->color ? ['Color', $h->color] : null,
                    $car?->plate !== null ? ['Plate', $car->plate_state.' '.$car->plate] : null, $car !== null ? ['Unit', str($car->unit_number)->after('Unit ')->toString()] : null,
                ]))],
                ['Keys', $keys],
            ],
            steps: [
                'Find the '.$color.$model.$plate.' at '.((string) $h?->parking ?: 'the spot above').'.',
                $h?->key_code ? 'Open the lockbox with the code and take the keys.' : 'Take the keys from the spot above.',
                'Have a wonderful trip. We are a call away if you need anything.',
            ],
            buttonLabel: 'Open my booking', buttonUrl: $manage,
            note: 'Questions or trouble finding the car? Call '.$this->business->phone().'. Your return time is '.LocalTime::format($r->return_at, 'D, M j · g:i A').'.',
            pill: 'Welcome to Destin', tone: 'ok',
        );
    }

    private function dropOff(Reservation $r, DocumentFacts $f, ?AirportHandoff $h, string $manage): EmailMessage
    {
        $code = (string) ($r->returnLocation->code ?? '');
        $parking = $this->policy->get("delivery.{$code}_parking");
        $keySpot = $this->policy->get("delivery.{$code}_key_spot");
        $keys = [['Where', 'Back in '.lcfirst((string) (is_string($keySpot) && $keySpot !== '' ? $keySpot : ($h->key_spot ?? 'the key spot you found them in')))]];
        if ($h?->key_code) {
            $keys[] = ['Code', $h->key_code.' (same code)'];
        }
        $fuel = $f->inspection(InspectionKind::Pickup)?->fuel;

        return new EmailMessage(
            subject: 'How to drop off the car at '.$this->code($r, 'return').' (#'.$r->number.')',
            eyebrow: 'Drop-off at the airport', heading: 'How to drop off the car',
            intro: 'We hope you had a great time on the coast! Leave the car at the airport the same way you found it. We check it after you leave and then release your deposit.',
            sections: [
                ['Where to leave it', [
                    ['Airport', $this->airport($r, 'return')],
                    ['Parking', is_string($parking) && $parking !== '' ? $parking : (string) ($h->parking ?? 'The lot where you picked it up')],
                    ['By', LocalTime::format($r->return_at, 'D, M j · g:i A')],
                ]],
                ['Keys', $keys],
            ],
            steps: ['Park in the lot and note the row and spot.', 'Put the keys back and tap "Car dropped off" in your booking.'],
            buttonLabel: 'I dropped off the car', buttonUrl: $manage,
            note: ($fuel !== null ? 'Fuel: return it at the same level ('.$fuel->label().'). ' : '').'After our check you get the inspection result, and your deposit hold is released, minus any charges under your agreement.',
            pill: 'Return tomorrow', tone: 'info',
        );
    }

    private function code(Reservation $r, string $end): string
    {
        $loc = $end === 'pickup' ? $r->pickupLocation : $r->returnLocation;

        return strtoupper((string) ($loc->code ?? ''));
    }

    private function airport(Reservation $r, string $end): string
    {
        $loc = $end === 'pickup' ? $r->pickupLocation : $r->returnLocation;

        return str((string) $loc?->name)->replace(' Airport', '')->toString();
    }
}
