<?php

namespace App\Domain\Reservations;

use App\Models\Location;
use App\Models\ReservationHold;
use App\Support\LocalTime;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\URL;

/**
 * "Continue on your phone" (spec §5 step 03, QA BUG-13): a QR code with a signed link that works for
 * 15 minutes and opens the same held car on the phone, at the drivers step, to take the license photo.
 * The renter's details are not in the link; nothing personal leaves the computer.
 */
final class PhoneHandoff
{
    public const MINUTES = 15;

    public const SESSION_KEY = 'book.handoff';

    public function link(ReservationHold $hold): string
    {
        return URL::temporarySignedRoute('book.phone', now()->addMinutes(self::MINUTES), ['token' => $hold->token]);
    }

    /** Inline SVG, drawn in the ink colour, for the link. */
    public function qrSvg(string $url): string
    {
        $options = new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
            'svgUseFillAttributes' => true,
            'moduleValues' => [],
            'drawLightModules' => false,
        ]);

        return (new QRCode($options))->render($url);
    }

    /** @return array<string, string> the /book query that rebuilds the trip of the hold */
    public function bookQuery(ReservationHold $hold): array
    {
        $trip = (array) $hold->trip;
        $code = fn (array $place) => isset($place['location_id']) ? (string) Location::query()->whereKey($place['location_id'])->value('code') : 'custom';
        $pickup = (array) ($trip['pickup_place'] ?? []);
        $return = (array) ($trip['return_place'] ?? []);
        $custom = isset($pickup['location_id']) ? $return : $pickup;

        return array_filter([
            'pickup' => LocalTime::format($hold->pickup_at, 'Y-m-d\TH:i'),
            'return' => LocalTime::format($hold->return_at, 'Y-m-d\TH:i'),
            'pickup_place' => $code($pickup),
            'return_place' => $code($return),
            'zip' => isset($custom['location_id']) ? null : ($custom['zip'] ?? null),
            'address' => isset($custom['location_id']) ? null : ($custom['address'] ?? null),
            'class' => (string) $hold->vehicleClass?->slug,
        ], fn ($v) => $v !== null && $v !== '');
    }
}
