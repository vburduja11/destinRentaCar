<?php

namespace App\Domain\Emails;

use App\Domain\Delivery\AirportHandoffs;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Deposit;
use App\Models\Driver;
use App\Models\EmailLog;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * When each email goes out. Called from the booking steps; every email waits until the step's
 * database transaction has committed, goes out once (a once-key per event) and never breaks the step.
 */
final class BookingNotifier
{
    public function __construct(private readonly Emails $emails) {}

    /** A booking is confirmed: online right after payment, by phone once paid in full. */
    public function booked(Reservation $r): void
    {
        $this->later(function () use ($r) {
            $this->emails->send(EmailKind::BookingConfirmed, $r, once: 'booked');
            if ($r->source === 'web') {
                $this->emails->send(EmailKind::StaffNewBooking, $r, once: 'booked');
            }
        });
    }

    /** Money in for a booking that already exists (balance, change, after-return). */
    public function paid(Payment $p): void
    {
        $r = $p->reservation;
        if ($r === null) {
            return;
        }
        $this->later(function () use ($r, $p) {
            $r->refresh();
            $confirmedNow = $r->status === ReservationStatus::Confirmed
                && ! EmailLog::query()->where('reservation_id', $r->id)->where('kind', EmailKind::BookingConfirmed)->exists();
            $confirmedNow
                ? $this->booked($r)
                : $this->emails->send(EmailKind::PaymentReceipt, $r, ['payment' => $p], once: 'pay:'.$p->id);
            app(AirportHandoffs::class)->checkReady($r);
        });
    }

    /** A gate for airport self-service may have just passed (signed online, approved, paid). */
    public function gatesChanged(Reservation $r): void
    {
        $this->later(fn () => app(AirportHandoffs::class)->checkReady($r->fresh() ?? $r));
    }

    public function driverSubmitted(Driver $driver): void
    {
        $this->later(function () use ($driver) {
            foreach ($this->upcoming($driver) as $r) {
                $this->emails->send(EmailKind::StaffLicenseToReview, $r, ['driver' => $driver], once: 'driver:'.$driver->id.':'.$driver->submitted_at?->getTimestamp());
            }
        });
    }

    public function driverDecided(Driver $driver, User $by): void
    {
        $kind = match ($driver->status) {
            DriverStatus::Approved => EmailKind::LicenseApproved,
            DriverStatus::NeedsPhoto => EmailKind::NewPhotoNeeded,
            DriverStatus::Rejected => EmailKind::LicenseNotApproved,
            default => null,
        };
        if ($kind === null) {
            return;
        }
        $this->later(function () use ($driver, $by, $kind) {
            foreach ($this->upcoming($driver) as $r) {
                $this->emails->send($kind, $r, ['driver' => $driver], $by, once: 'driver:'.$driver->id.':'.$driver->reviewed_at?->getTimestamp());
                app(AirportHandoffs::class)->checkReady($r);
            }
        });
    }

    public function depositHeld(Deposit $d): void
    {
        $this->later(fn () => $this->emails->send(EmailKind::DepositHoldPlaced, $d->reservation, ['deposit' => $d], once: 'hold:'.$d->id));
    }

    /** The hold is released or settled after the return: charges first (if any), then "Trip complete". */
    public function depositSettled(Deposit $d): void
    {
        $r = $d->reservation;
        if (! in_array($r->status, [ReservationStatus::Returned, ReservationStatus::Closed], true)) {
            return;
        }
        $this->later(function () use ($r, $d) {
            $charged = $r->lines()->where('stage', 'return')->exists() || (int) $r->deposits()->sum('kept_cents') > 0;
            if ($r->lines()->where('stage', 'return')->exists()) {
                $this->emails->send(EmailKind::AdditionalCharges, $r, once: 'charges');
            }
            $this->emails->send(EmailKind::TripComplete, $r, ['deposit' => $d->fresh()], once: 'complete');
            // SEO phase 2: a good return (no return charges, nothing kept from the hold) gets a review request,
            // only once the agency has set the Google review link.
            if (! $charged && app(EmailBuilder::class)->reviewUrl() !== null) {
                $this->emails->send(EmailKind::ReviewRequest, $r, once: 'review');
            }
        });
    }

    public function refunded(Refund $refund): void
    {
        $r = $refund->reservation;
        if ($r === null) {
            return;
        }
        $this->later(fn () => $this->emails->send(EmailKind::RefundIssued, $r, ['refund' => $refund], once: 'refund:'.$refund->id));
    }

    /** An off-session charge the renter was not there for was declined: tell the bookings team. */
    public function paymentFailed(Reservation $r, int $amountCents, string $card, string $reason, string $what, string $key): void
    {
        $this->later(fn () => $this->emails->send(EmailKind::StaffPaymentFailed, $r, ['amount' => $amountCents, 'card' => $card, 'reason' => $reason, 'what' => $what], once: 'failed:'.$key));
    }

    public function depositExpiring(Deposit $d): void
    {
        $this->later(fn () => $this->emails->send(EmailKind::StaffDepositExpiring, $d->reservation, ['deposit' => $d], once: 'expiring:'.$d->id));
    }

    public function disputeOpened(Reservation $r, string $disputeId, int $amountCents, string $reason, ?string $due): void
    {
        $this->later(fn () => $this->emails->send(EmailKind::StaffDisputeOpened, $r, ['amount' => $amountCents, 'reason' => $reason, 'due' => $due], once: 'dispute:'.$disputeId));
    }

    /** @return iterable<Reservation> the driver's bookings that have not started yet */
    private function upcoming(Driver $driver): iterable
    {
        return $driver->reservations()->whereIn('reservations.status', [ReservationStatus::Confirmed, ReservationStatus::PendingPayment])
            ->where('pickup_at', '>', now()->subDay())->orderBy('pickup_at')->get();
    }

    private function later(callable $send): void
    {
        DB::afterCommit(fn () => rescue($send, report: true));
    }
}
