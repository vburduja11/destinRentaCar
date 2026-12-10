<?php

namespace App\Models;

use App\Domain\Inspections\Fuel;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\InspectionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A pickup or return inspection (Figma A07): 5 steps, saved after each one.
 *
 * @property int $id
 * @property int $reservation_id
 * @property int|null $vehicle_id
 * @property InspectionKind $kind
 * @property InspectionStatus $status
 * @property int $step
 * @property int|null $odometer
 * @property Fuel|null $fuel
 * @property array<string, string>|null $checks
 * @property string|null $check_note
 * @property array<string, array{rating: string, cost_cents: int|null, note: string|null}>|null $conditions
 * @property string|null $cleanliness
 * @property list<list<array{0: float|int, 1: float|int}>>|null $renter_signature
 * @property bool $renter_absent
 * @property string|null $renter_signed_via
 * @property int|null $staff_id
 * @property int|null $started_by
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Reservation $reservation
 * @property-read Vehicle|null $vehicle
 * @property-read User|null $staff
 */
class Inspection extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => InspectionKind::class,
            'status' => InspectionStatus::class,
            'fuel' => Fuel::class,
            'step' => 'integer',
            'odometer' => 'integer',
            'checks' => 'array',
            'conditions' => 'array',
            'renter_signature' => 'array',
            'renter_absent' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<User, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    /** @return HasMany<InspectionDamage, $this> */
    public function damages(): HasMany
    {
        return $this->hasMany(InspectionDamage::class)->orderBy('number');
    }

    /** @return HasMany<InspectionPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(InspectionPhoto::class);
    }

    public function isDone(): bool
    {
        return $this->status === InspectionStatus::Completed;
    }

    public function title(): string
    {
        return $this->kind->label().' inspection'.($this->vehicle ? ' · '.$this->vehicle->label() : '');
    }

    /** The renter's drawn signature as an SVG path. */
    public function signaturePath(): ?string
    {
        if (! is_array($this->renter_signature) || $this->renter_signature === []) {
            return null;
        }

        return collect($this->renter_signature)
            ->map(fn (array $stroke) => collect($stroke)->map(fn (array $p, int $i) => ($i === 0 ? 'M' : 'L').round((float) $p[0], 1).' '.round((float) $p[1], 1))->implode(' '))
            ->implode(' ');
    }
}
