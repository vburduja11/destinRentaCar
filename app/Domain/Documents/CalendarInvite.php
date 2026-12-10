<?php

namespace App\Domain\Documents;

use App\Domain\Settings\BusinessIdentity;
use App\Models\Reservation;
use App\Support\LocalTime;

/** The pickup as a calendar event (.ics): attached to "Booking confirmed" and downloadable after booking. */
final class CalendarInvite
{
    public function __construct(private readonly BusinessIdentity $business) {}

    public function for(Reservation $reservation): string
    {
        $reservation->loadMissing(['vehicleClass', 'pickupLocation']);
        $where = $reservation->pickupLocation->name ?? trim(($reservation->pickup_address ?? '').' '.($reservation->pickup_zip ?? ''));
        $esc = fn (string $v) => addcslashes($v, ",;\\\n");

        return implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//'.$esc($this->business->name()).'//Booking//EN',
            'BEGIN:VEVENT',
            'UID:'.$reservation->number.'@'.parse_url((string) config('app.url'), PHP_URL_HOST),
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$reservation->pickup_at->utc()->format('Ymd\THis\Z'),
            'DTEND:'.$reservation->pickup_at->utc()->addMinutes(30)->format('Ymd\THis\Z'),
            'SUMMARY:'.$esc('Pickup: '.$reservation->number.' · '.$reservation->vehicleClass->displayName()),
            'LOCATION:'.$esc($where),
            'DESCRIPTION:'.$esc('Return '.LocalTime::format($reservation->return_at, 'D, M j · g:i A').'. Manage your booking at '.route('booking.manage').'.'),
            'END:VEVENT',
            'END:VCALENDAR',
        ])."\r\n";
    }
}
