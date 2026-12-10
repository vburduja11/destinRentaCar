<?php

namespace App\Domain\Manage;

use App\Domain\Drivers\DriverStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Settings\Policy;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Rule 24 "Refund if a driver is rejected": when nobody left on the booking may drive, staff cancel it with
 * the refund the rule says (full, the rule 10 cancellation refund, or none). The deposit hold is released.
 */
final class RejectedDriverRefund
{
    private const LABELS = ['full' => 'full refund', 'cancellation_policy' => 'cancellation rules', 'none' => 'no refund'];

    public function __construct(private readonly Policy $policy, private readonly Cancellation $cancellation) {}

    /** False when it does not apply (no rejected driver, or the booking has started or ended). */
    public function applies(Reservation $reservation): bool
    {
        return in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::PendingPayment], true)
            && $reservation->drivers()->where('drivers.status', DriverStatus::Rejected)->exists();
    }

    public function quote(Reservation $reservation): CancelQuote
    {
        if (! $this->applies($reservation)) {
            throw ValidationException::withMessages(['refund' => 'No driver on this booking was rejected.']);
        }
        if ($reservation->drivers()->where('drivers.status', DriverStatus::Approved)->exists()) {
            throw ValidationException::withMessages(['refund' => 'Another driver on this booking is approved. Offer them the car before refunding.']);
        }
        $paid = $this->cancellation->paid($reservation);

        return match ($this->policy->get('money.driver_rejected_refund')) {
            'full' => new CancelQuote($paid, 0, $paid, free: true),
            'none' => new CancelQuote($paid, $paid, 0),
            'cancellation_policy' => $this->byCancellationRules($reservation),
            default => throw ValidationException::withMessages(['refund' => 'Set the refund for a rejected driver in rule 24 first.']),
        };
    }

    public function apply(Reservation $reservation, User $by): CancelQuote
    {
        $quote = $this->quote($reservation);
        $rule = self::LABELS[(string) $this->policy->get('money.driver_rejected_refund')];
        $this->cancellation->close($reservation, $quote->refundCents, 'Driver not approved', $by, "Booking cancelled: driver not approved (rule 24: {$rule})", 'Driver not approved');

        return $quote;
    }

    private function byCancellationRules(Reservation $reservation): CancelQuote
    {
        $q = $this->cancellation->quote($reservation);
        if ($q->blocked !== null) {
            throw ValidationException::withMessages(['refund' => 'Rule 24 follows the cancellation rules, and rule 10 is not set yet.']);
        }

        return $q;
    }
}
