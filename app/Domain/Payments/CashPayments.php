<?php

namespace App\Domain\Payments;

use App\Domain\Emails\BookingNotifier;
use App\Domain\Settings\Policy;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rule 19: "Record cash payment" in the workspace, only while the Owner has turned cash on.
 * Full amount owed only (no partial payments).
 */
final class CashPayments
{
    public function __construct(private readonly Policy $policy, private readonly BalancePayments $balances, private readonly BookingNotifier $notifier) {}

    public function enabled(): bool
    {
        return $this->policy->get('money.cash_enabled') === true;
    }

    public function record(Reservation $reservation, User $by): Payment
    {
        if (! $this->enabled()) {
            throw ValidationException::withMessages(['cash' => 'Cash is off. Only the Owner can turn it on (rule 19).']);
        }

        $payment = DB::transaction(function () use ($reservation, $by) {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $owed = $this->balances->owed($reservation);
            if ($owed === 0) {
                throw ValidationException::withMessages(['cash' => 'Nothing is owed on this booking.']);
            }
            $payment = $reservation->payments()->create([
                'customer_id' => $reservation->customer_id, 'purpose' => 'balance', 'method' => 'cash',
                'status' => PaymentStatus::Succeeded, 'amount_cents' => $owed, 'paid_at' => now(),
                'idempotency_key' => 'res:'.$reservation->number.':cash:'.($reservation->payments()->count() + 1).':'.$reservation->id,
            ]);
            activity()->performedOn($reservation)->causedBy($by)->withProperties(['amount_cents' => $owed])->log('Cash recorded · '.Money::format($owed));
            $this->balances->settle($reservation);

            return $payment;
        });
        $this->notifier->paid($payment);

        return $payment;
    }
}
