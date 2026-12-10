<?php

namespace App\Domain\Manage;

use App\Domain\Emails\EmailKind;
use App\Domain\Emails\Emails;
use App\Domain\Payments\BalancePayments;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * "Send pay link" (Figma A05): emails the renter a signed link straight to the payment page of their
 * booking. The link works for 72 hours; staff can send a new one at any time.
 */
final class PayLinks
{
    public const HOURS = 72;

    public function __construct(private readonly ManageAccess $access, private readonly BalancePayments $balances, private readonly Emails $emails) {}

    public function send(Reservation $reservation, ?User $by = null): string
    {
        $owed = $this->balances->owed($reservation);
        if ($owed === 0) {
            throw ValidationException::withMessages(['pay' => 'Nothing is owed on this booking.']);
        }
        $email = (string) $reservation->customer?->email;
        if ($email === '') {
            throw ValidationException::withMessages(['pay' => 'This booking has no email address.']);
        }

        $url = $this->access->link($reservation, self::HOURS * 60, 'pay');
        $this->emails->send(EmailKind::PayLink, $reservation, ['url' => $url, 'amount' => $owed], $by);
        activity()->performedOn($reservation)->causedBy($by)->withProperties(['email' => $email, 'amount_cents' => $owed])->log('Pay link sent');

        return $url;
    }
}
