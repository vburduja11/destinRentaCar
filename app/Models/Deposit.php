<?php

namespace App\Models;

use App\Domain\Deposits\DepositStatus;
use App\Domain\Payments\CardDetails;
use App\Models\Concerns\LogsFleetActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One deposit hold (a manual-capture PaymentIntent). Keeps only Stripe IDs, brand, last 4, expiry and funding.
 *
 * @property int $id
 * @property int $reservation_id
 * @property int $attempt
 * @property DepositStatus $status
 * @property int $amount_cents
 * @property int $kept_cents
 * @property string $idempotency_key
 * @property string|null $stripe_payment_intent_id
 * @property string|null $client_secret
 * @property string|null $stripe_payment_method_id
 * @property string|null $card_brand
 * @property string|null $card_last4
 * @property string|null $failure_code
 * @property Carbon|null $place_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $release_at
 * @property Carbon|null $placed_at
 * @property Carbon|null $settled_at
 * @property string|null $settle_reason
 * @property Carbon|null $expiry_alerted_at
 */
class Deposit extends Model
{
    use LogsFleetActivity;

    protected $guarded = ['id'];

    protected $hidden = ['client_secret'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->dontLogEmptyChanges()
            ->logExcept(['created_at', 'updated_at', 'client_secret']);
    }

    protected function casts(): array
    {
        return [
            'status' => DepositStatus::class,
            'amount_cents' => 'integer',
            'kept_cents' => 'integer',
            'card_exp_month' => 'integer',
            'card_exp_year' => 'integer',
            'place_at' => 'datetime',
            'expires_at' => 'datetime',
            'release_at' => 'datetime',
            'placed_at' => 'datetime',
            'settled_at' => 'datetime',
            'expiry_alerted_at' => 'datetime',
        ];
    }

    public function card(): ?CardDetails
    {
        return $this->card_brand !== null && $this->card_last4 !== null
            ? new CardDetails($this->card_brand, $this->card_last4, $this->card_exp_month, $this->card_exp_year, $this->card_funding)
            : null;
    }

    /** "In 20 h", "In 2 days", "Expired" — for the Deposits held list. */
    public function expiresIn(): ?string
    {
        if ($this->expires_at === null) {
            return null;
        }
        $hours = (int) floor(now()->diffInHours($this->expires_at, false));

        return match (true) {
            $hours < 0 => 'Expired',
            $hours < 48 => 'In '.max(1, $hours).' h',
            default => 'In '.(int) floor($hours / 24).' days',
        };
    }

    /** Red under a day, amber under three, green otherwise (Figma A12). */
    public function expiryTone(): string
    {
        $hours = $this->expires_at === null ? PHP_INT_MAX : now()->diffInHours($this->expires_at, false);

        return match (true) {
            $hours < 24 => 'error',
            $hours < 72 => 'warning',
            default => 'success',
        };
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function placer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function settler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by');
    }
}
