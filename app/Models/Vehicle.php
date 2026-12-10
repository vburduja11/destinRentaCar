<?php

namespace App\Models;

use App\Domain\Fleet\VehicleStatus;
use App\Models\Concerns\LogsFleetActivity;
use App\Support\LocalTime;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One car (Notion I2 vehicles).
 *
 * @property int $id
 * @property int $vehicle_class_id
 * @property string $unit_number
 * @property string|null $plate
 * @property string $plate_state
 * @property int|null $seats
 * @property string|null $fuel_type
 * @property int|null $odometer
 * @property VehicleStatus $status
 * @property-read VehicleClass $vehicleClass
 */
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    use LogsFleetActivity;
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => VehicleStatus::class,
            'acquired_on' => 'date',
            'odometer' => 'integer',
            'seats' => 'integer',
            'daily_rate_override_cents' => 'integer',
            'acquisition_cost_cents' => 'integer',
        ];
    }

    /** @return BelongsTo<VehicleClass, $this> */
    public function vehicleClass(): BelongsTo
    {
        return $this->belongsTo(VehicleClass::class);
    }

    /** @return HasMany<VehiclePhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(VehiclePhoto::class)->orderByDesc('is_primary')->orderBy('sort');
    }

    /** @return HasMany<VehicleCost, $this> */
    public function costs(): HasMany
    {
        return $this->hasMany(VehicleCost::class)->latest('incurred_on');
    }

    /** @return HasMany<VehicleBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(VehicleBlock::class)->orderBy('starts_at');
    }

    /** Own photo first, else the class photo. */
    public function imageUrl(): ?string
    {
        $photo = $this->photos->first();

        return $photo ? VehicleClass::urlFor($photo->path) : $this->vehicleClass->imageUrl();
    }

    /** Card line under the name. Bookings join this in Phase 4; for now, the next block. */
    public function nextEventLine(): ?string
    {
        $block = $this->blocks()->where('ends_at', '>=', now())->first();

        return $block ? $block->reason.' · '.LocalTime::format($block->starts_at, 'M j') : null;
    }

    /** "Sport cars · 4 seats · Gas · Plate FL SAMPLE3 · 12,480 miles" (Figma A09b). */
    public function factsLine(): string
    {
        $seats = $this->seats ?? $this->vehicleClass->seats;

        return collect([
            $this->vehicleClass->category->label(),
            $seats ? $seats.' seats' : null,
            $this->fuel_type,
            $this->plate ? 'Plate '.$this->plate_state.' '.$this->plate : null,
            $this->odometer !== null ? number_format($this->odometer).' miles' : null,
        ])->filter()->implode(' · ');
    }

    /** @return HasMany<Reservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** What staff and renters see for a car: its model and plate, e.g. "Toyota Camry · FL ABC123" (owner, Dec 10: no "Unit 12"). */
    public function label(): string
    {
        return $this->vehicleClass->name.' · '.$this->plateLine();
    }

    public function plateLine(): string
    {
        return $this->plate ? $this->plate_state.' '.$this->plate : 'no plate yet';
    }
}
