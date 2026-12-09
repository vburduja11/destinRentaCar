<?php

namespace App\Models;

use App\Domain\Payments\CardDetails;
use App\Domain\Payments\PaymentStatus;
use App\Models\Concerns\LogsFleetActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money in, one row per PaymentIntent (or cash). Holds only Stripe IDs, brand, last 4, expiry and funding.
 *
 * @property int|null $reservation_id
 * @property int|null $reservation_hold_id
 * @property int|null $customer_id
 * @property string $purpose
 * @property string $method
 * @property PaymentStatus $status
 * @property int $amount_cents
 * @property string|null $idempotency_key
 * @property string|null $stripe_payment_intent_id
 * @property string|null $card_brand
 * @property string|null $card_last4
 * @property string|null $card_funding
 * @property string|null $failure_code
 * @property bool $needs_refund
 * @property Carbon|null $paid_at
 */
class Payment extends Model
{
    use LogsFleetActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount_cents' => 'integer',
            'card_exp_month' => 'integer',
            'card_exp_year' => 'integer',
            'needs_refund' => 'boolean',
            'paid_at' => 'datetime',
        ];
    }

    public function card(): ?CardDetails
    {
        return $this->card_brand !== null && $this->card_last4 !== null
            ? new CardDetails($this->card_brand, $this->card_last4, $this->card_exp_month, $this->card_exp_year, $this->card_funding)
            : null;
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<ReservationHold, $this> */
    public function hold(): BelongsTo
    {
        return $this->belongsTo(ReservationHold::class, 'reservation_hold_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
