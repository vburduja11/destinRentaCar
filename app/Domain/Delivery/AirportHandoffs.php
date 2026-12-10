<?php

namespace App\Domain\Delivery;

use App\Domain\Agreements\AgreementStatus;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Emails\EmailKind;
use App\Domain\Emails\Emails;
use App\Domain\Reservations\ReservationStatus;
use App\Models\AirportHandoff;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Airport self-service pickup (spec §15, owner decisions Dec 9). Nobody meets the renter, so three gates must
 * pass first: every driver approved, the agreement signed online, the booking paid in full. Then staff get
 * "Ready to deliver" (S06); when they record where the car and keys are, the renter gets the welcome email
 * (C13). Neither goes out before the gates, and neither twice.
 */
final class AirportHandoffs
{
    public const AIRPORTS = ['vps', 'ecp', 'dts'];

    public function __construct(private readonly Emails $emails) {}

    public function isAirport(Reservation $r): bool
    {
        return in_array($r->pickupLocation?->code, self::AIRPORTS, true);
    }

    public function isAirportReturn(Reservation $r): bool
    {
        return in_array($r->returnLocation?->code, self::AIRPORTS, true);
    }

    /** @return array{license: bool, signed: bool, paid: bool} */
    public function gates(Reservation $r): array
    {
        $drivers = $r->drivers()->get();

        return [
            'license' => $drivers->isNotEmpty() && $drivers->every(fn ($d) => $d->status === DriverStatus::Approved),
            'signed' => $r->agreements()->where('status', AgreementStatus::Signed)->exists(),
            'paid' => $r->balanceCents() <= 0,
        ];
    }

    public function ready(Reservation $r): bool
    {
        return $this->isAirport($r) && $r->status === ReservationStatus::Confirmed && ! in_array(false, $this->gates($r), true);
    }

    /** Called after each gate can change; sends S06 the first time all three pass. */
    public function checkReady(Reservation $r): void
    {
        if ($this->ready($r)) {
            $this->emails->send(EmailKind::StaffReadyToDeliver, $r, once: 'ready');
        }
    }

    /**
     * Staff parked the car: save the spot, the key spot and the optional code, then welcome the renter (once).
     *
     * @param  array{parking?: string, color?: string|null, key_spot?: string, key_code?: string|null}  $data
     */
    public function record(Reservation $r, array $data, User $by): AirportHandoff
    {
        if (! $this->ready($r)) {
            $missing = array_keys(array_filter($this->gates($r), fn (bool $ok) => ! $ok));
            throw ValidationException::withMessages(['handoff' => $this->isAirport($r)
                ? 'Not yet: '.implode(', ', array_map(fn ($g) => ['license' => 'license approval', 'signed' => 'signed agreement', 'paid' => 'payment in full'][$g], $missing)).'.'
                : 'This booking is not an airport pickup.']);
        }
        if ($r->vehicle_id === null) {
            throw ValidationException::withMessages(['handoff' => 'Assign a car first.']);
        }
        $parking = trim((string) ($data['parking'] ?? ''));
        $keySpot = trim((string) ($data['key_spot'] ?? ''));
        if ($parking === '' || $keySpot === '') {
            throw ValidationException::withMessages(['handoff' => 'Write where the car is parked and where the keys are.']);
        }
        $code = trim((string) ($data['key_code'] ?? ''));
        $color = trim((string) ($data['color'] ?? ''));

        $handoff = DB::transaction(function () use ($r, $parking, $color, $keySpot, $code, $by) {
            $handoff = AirportHandoff::updateOrCreate(['reservation_id' => $r->id], [
                'parking' => mb_substr($parking, 0, 200), 'color' => $color !== '' ? mb_substr($color, 0, 40) : null, 'key_spot' => mb_substr($keySpot, 0, 200),
                'key_code' => $code !== '' ? mb_substr($code, 0, 40) : null, 'recorded_by' => $by->id, 'recorded_at' => now(),
            ]);
            // Never the code in the log.
            activity()->performedOn($r)->causedBy($by)->log('Airport handoff recorded: '.$parking);

            return $handoff;
        });
        $this->emails->send(EmailKind::GoodToGo, $r, ['handoff' => $handoff], $by, once: 'welcome');

        return $handoff;
    }
}
