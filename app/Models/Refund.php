<?php

namespace App\Models;

use App\Domain\Deposits\RefundStatus;
use App\Models\Concerns\LogsFleetActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money sent back on a card payment. Full or part, always with a reason.
 *
 * @property int $id
 * @property int|null $reservation_id
 * @property int $payment_id
 * @property int $amount_cents
 * @property string $reason
 * @property RefundStatus $status
 * @property string $idempotency_key
 * @property string|null $stripe_refund_id
 * @property string|null $failure_reason
 * @property int|null $created_by
 * @property Carbon|null $refunded_at
 */
class Refund extends Model
{
    use LogsFleetActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => RefundStatus::class, 'amount_cents' => 'integer', 'refunded_at' => 'datetime'];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
