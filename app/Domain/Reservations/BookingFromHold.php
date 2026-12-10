<?php

namespace App\Domain\Reservations;

use App\Domain\Agreements\AgreementIssuer;
use App\Domain\Deposits\Deposits;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Emails\BookingNotifier;
use App\Models\Driver;
use App\Models\Reservation;
use App\Models\ReservationHold;

/**
 * Turns a hold into a booking: the trip as priced, its extras, the driver, the rental agreement and the
 * deposit schedule. Online it runs once Stripe says paid; a phone booking runs it before payment.
 * Call inside a transaction with the hold row locked.
 */
final class BookingFromHold
{
    public function __construct(private readonly AgreementIssuer $agreements, private readonly Deposits $deposits) {}

    public function create(ReservationHold $hold, ReservationStatus $status, string $source): Reservation
    {
        $trip = $hold->trip;
        $quote = $trip['quote'];
        $pickup = $trip['pickup_place'];
        $return = $trip['return_place'];

        $reservation = Reservation::create([
            'number' => $hold->booking_number,
            'status' => $status,
            'source' => $source,
            'customer_id' => $hold->customer_id,
            'reservation_hold_id' => $hold->id,
            'vehicle_class_id' => $hold->vehicle_class_id,
            'pickup_at' => $hold->pickup_at,
            'return_at' => $hold->return_at,
            'pickup_location_id' => $pickup['location_id'],
            'pickup_address' => $pickup['address'],
            'pickup_zip' => $pickup['zip'],
            'return_location_id' => $return['location_id'],
            'return_address' => $return['address'],
            'return_zip' => $return['zip'],
            'days' => $quote['days'],
            'subtotal_cents' => $quote['subtotal_cents'],
            'tax_cents' => $quote['tax_cents'],
            'total_cents' => $hold->total_cents,
            'quote' => $quote,
        ]);

        // Each extra keeps the amount it was priced at (the quote's addon lines, by name).
        $priced = [];
        foreach (is_array($quote['lines'] ?? null) ? $quote['lines'] : [] as $line) {
            if (is_array($line) && ($line['kind'] ?? null) === 'addon') {
                $priced[(string) $line['label']] = (int) $line['amount_cents'];
            }
        }
        foreach ($hold->addons()->with('addon')->get() as $row) {
            $reservation->addons()->create([
                'addon_id' => $row->addon_id,
                'quantity' => $row->quantity,
                'amount_cents' => $priced[$row->addon->name] ?? 0,
            ]);
        }

        // The renter's license and insurance card go to the staff queue (rule 22: checked by hand).
        $driver = $hold->driver_id !== null ? Driver::query()->find($hold->driver_id) : null;
        if ($driver !== null) {
            $driver->update(['customer_id' => $hold->customer_id, 'status' => DriverStatus::Pending, 'submitted_at' => now()]);
            app(BookingNotifier::class)->driverSubmitted($driver);
            $reservation->drivers()->attach($driver->id, ['role' => 'main']);
        }

        // The rental agreement (RA-…) with today's terms, to sign online or at pickup (rule 25).
        $this->agreements->issue($reservation);

        // Rule 5: a hold placed by itself (before pickup or at booking) waits in the queue; at pickup, staff place it.
        $this->deposits->schedule($reservation);

        $hold->update(['converted_at' => now()]);

        return $reservation;
    }
}
