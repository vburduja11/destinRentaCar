<?php

namespace App\Domain\Reservations;

use App\Domain\Agreements\AgreementStatus;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Manage\ChangeStatus;
use App\Models\Reservation;

/**
 * The one status staff see for a booking (Figma A03 status column, A05 header, A01 lists): the most
 * pressing thing about it, in this order — money owed, a change to confirm, the license, the agreement.
 */
final readonly class BookingStatus
{
    public function __construct(public string $label, public string $tone, public string $key) {}

    public static function for(Reservation $r): self
    {
        return match ($r->status) {
            ReservationStatus::Cancelled => new self('Cancelled', 'neutral', 'cancelled'),
            ReservationStatus::NoShow => new self('No-show', 'error', 'no_show'),
            ReservationStatus::Closed => new self('Closed', 'neutral', 'closed'),
            ReservationStatus::Returned => new self('Returned', 'neutral', 'returned'),
            ReservationStatus::CheckedOut => $r->return_at->isPast()
                ? new self('Overdue', 'error', 'overdue')
                : new self('Out now', 'accent', 'out'),
            ReservationStatus::PendingPayment => new self('Awaiting payment', 'error', 'awaiting_payment'),
            ReservationStatus::Confirmed => self::beforePickup($r),
        };
    }

    private static function beforePickup(Reservation $r): self
    {
        if ($r->balanceCents() > 0) {
            return new self('Awaiting payment', 'error', 'awaiting_payment');
        }
        if ($r->changes()->where('status', ChangeStatus::Requested)->exists()) {
            return new self('Change requested', 'info', 'change_requested');
        }
        if ($r->drivers()->whereIn('status', [DriverStatus::Pending, DriverStatus::NeedsPhoto, DriverStatus::Rejected, DriverStatus::Draft])->exists()) {
            return new self('License review', 'warning', 'license_review');
        }
        $agreement = $r->agreements()->where('status', '!=', AgreementStatus::Voided)->latest('id')->first();
        if ($agreement !== null && $agreement->status !== AgreementStatus::Signed) {
            return new self('Unsigned', 'info', 'unsigned');
        }

        return new self('Confirmed', 'brand', 'confirmed');
    }
}
