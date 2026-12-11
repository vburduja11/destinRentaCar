<?php

namespace App\Models;

use App\Domain\Deposits\RefundStatus;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Concerns\LogsFleetActivity;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A booking. Web bookings are made from a paid hold (Phase 6); drivers join in Phase 7.
 *
 * @property string|null $number
 * @property ReservationStatus $status
 * @property int|null $customer_id
 * @property int|null $reservation_hold_id
 * @property int|null $pickup_location_id
 * @property int|null $return_location_id
 * @property string|null $pickup_address
 * @property string|null $pickup_zip
 * @property string|null $return_address
 * @property string|null $return_zip
 * @property array<string, mixed>|null $quote
 * @property int $vehicle_class_id
 * @property int|null $vehicle_id
 * @property Carbon $pickup_at
 * @property Carbon $return_at
 * @property int $days
 * @property-read ReservationHold|null $hold
 * @property int $total_cents
 */
class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory, LogsFleetActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'review_flags' => 'array',
            'status' => ReservationStatus::class,
            'pickup_at' => 'datetime',
            'return_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'dropped_off_at' => 'datetime',
            'days' => 'integer',
            'subtotal_cents' => 'integer',
            'tax_cents' => 'integer',
            'total_cents' => 'integer',
            'quote' => 'array',
            'deposit_card_exp_month' => 'integer',
            'deposit_card_exp_year' => 'integer',
        ];
    }

    /** @return BelongsTo<VehicleClass, $this> */
    public function vehicleClass(): BelongsTo
    {
        return $this->belongsTo(VehicleClass::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function pickupLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'pickup_location_id');
    }

    /** @return BelongsTo<Location, $this> */
    public function returnLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'return_location_id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Balance = total + charges added since (return charges, refund adjustments) − payments + refunds (spec §10).
     * A deposit hold is not a payment; only the part kept from it is.
     */
    public function balanceCents(): int
    {
        $paid = (int) $this->payments()->where('status', PaymentStatus::Succeeded)->where('purpose', '!=', 'deposit')->sum('amount_cents');
        $lines = (int) $this->lines()->sum('amount_cents');
        $refunded = (int) $this->refunds()->whereIn('status', [RefundStatus::Pending, RefundStatus::Succeeded])->sum('amount_cents');

        return $this->total_cents + $lines - $paid + $refunded;
    }

    /** @return BelongsTo<ReservationHold, $this> the checkout hold it came from (online bookings) */
    public function hold(): BelongsTo
    {
        return $this->belongsTo(ReservationHold::class, 'reservation_hold_id');
    }

    /** @return HasMany<BookingChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(BookingChange::class);
    }

    /** @return HasMany<Deposit, $this> */
    public function deposits(): HasMany
    {
        return $this->hasMany(Deposit::class)->orderBy('attempt');
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /** @return BelongsToMany<Driver, $this> */
    public function drivers(): BelongsToMany
    {
        return $this->belongsToMany(Driver::class, 'reservation_drivers')->withPivot('role')->withTimestamps()->orderByPivot('id');
    }

    /** @return HasMany<Inspection, $this> */
    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class)->orderBy('id');
    }

    /** @return HasMany<ReservationLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ReservationLine::class)->orderBy('id');
    }

    /** @return HasMany<Agreement, $this> */
    public function agreements(): HasMany
    {
        return $this->hasMany(Agreement::class)->orderByDesc('version');
    }

    /** @return HasMany<ReservationAddon, $this> */
    public function addons(): HasMany
    {
        return $this->hasMany(ReservationAddon::class);
    }

    /** @param Builder<Reservation> $query */
    public function scopeHoldingInventory(Builder $query): void
    {
        $query->whereIn('status', array_map(fn (ReservationStatus $s) => $s->value, ReservationStatus::inventoryHolding()));
    }
}
