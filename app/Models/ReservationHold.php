<?php

namespace App\Models;

use Database\Factories\ReservationHoldFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A car kept aside while one customer checks out (rule: booking.hold_minutes).
 *
 * @property string $token
 * @property string|null $booking_number
 * @property int|null $customer_id
 * @property string|null $session_id
 * @property int $vehicle_class_id
 * @property Carbon $pickup_at
 * @property Carbon $return_at
 * @property array<string, mixed> $trip
 * @property int $total_cents
 * @property Carbon $expires_at
 * @property Carbon|null $released_at
 * @property Carbon|null $converted_at
 * @property int|null $driver_id
 */
class ReservationHold extends Model
{
    /** @use HasFactory<ReservationHoldFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'pickup_at' => 'datetime',
            'return_at' => 'datetime',
            'expires_at' => 'datetime',
            'released_at' => 'datetime',
            'converted_at' => 'datetime',
            'trip' => 'array',
            'total_cents' => 'integer',
        ];
    }

    public function isActive(): bool
    {
        return $this->released_at === null && $this->converted_at === null && $this->expires_at->isFuture();
    }

    /** @param Builder<ReservationHold> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('released_at')->whereNull('converted_at')->where('expires_at', '>', now());
    }

    /** @return BelongsTo<VehicleClass, $this> */
    public function vehicleClass(): BelongsTo
    {
        return $this->belongsTo(VehicleClass::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<ReservationHoldAddon, $this> */
    public function addons(): HasMany
    {
        return $this->hasMany(ReservationHoldAddon::class);
    }
}
