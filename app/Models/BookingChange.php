<?php

namespace App\Models;

use App\Domain\Manage\ChangeStatus;
use App\Models\Concerns\LogsFleetActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A change to a booking from Manage My Booking: new dates, extras or a driver. It is applied only
 * once the difference is paid in full (or right away when the price goes down or stays the same).
 *
 * @property int $id
 * @property int $reservation_id
 * @property string $kind
 * @property ChangeStatus $status
 * @property array<string, mixed> $payload
 * @property array<string, mixed> $quote
 * @property int $old_total_cents
 * @property int $new_total_cents
 * @property int $difference_cents
 * @property string $source
 * @property Carbon|null $applied_at
 */
class BookingChange extends Model
{
    use LogsFleetActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => ChangeStatus::class,
            'payload' => 'array',
            'quote' => 'array',
            'old_total_cents' => 'integer',
            'new_total_cents' => 'integer',
            'difference_cents' => 'integer',
            'applied_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
