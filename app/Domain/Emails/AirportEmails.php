<?php

namespace App\Domain\Emails;

use App\Domain\Documents\DocumentFacts;
use App\Domain\Settings\BusinessIdentity;
use App\Filament\Pages\ReservationWorkspace;
use App\Models\Reservation;
use App\Support\LocalTime;

/** Airport self-service emails (spec §15, Figma C13 503:1115, C14 503:1206, S06 503:1284). */
final class AirportEmails
{
    public function __construct(private readonly BusinessIdentity $business) {}

    /** @param array<string, mixed> $ctx */
    public function build(EmailKind $kind, Reservation $r, DocumentFacts $f, array $ctx): EmailMessage
    {
        $no = '#'.$r->number;
        $airport = $r->pickupLocation?->siteTitle() ?? 'the airport';

        return match ($kind) {
            EmailKind::StaffReadyToDeliver => new EmailMessage(
                subject: 'Ready to deliver: '.$no.' at '.$airport,
                eyebrow: 'Ready to deliver', heading: $no.' · '.$airport,
                intro: 'License approved, agreement signed and paid in full. Park the car and record where it is; that sends the renter "Good to go".',
                rows: [['Renter', (string) $r->customer?->name], ['Car', $f->car()], ['Pick up', LocalTime::format($r->pickup_at, 'D, M j · g:i A')], ['Airport', $airport]],
                buttonLabel: 'Record car location', buttonUrl: ReservationWorkspace::getUrl(['number' => $r->number, 'tab' => 'delivery']),
                note: 'Renter questions go to '.$this->business->phone().'.', pill: 'Ready', tone: 'brand',
            ),
            default => throw new \LogicException('Built with the airport handoff: '.$kind->value),
        };
    }
}
