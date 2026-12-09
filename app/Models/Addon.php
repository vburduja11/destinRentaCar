<?php

namespace App\Models;

use App\Domain\Extras\AddonUnitStatus;
use App\Domain\Settings\Policy;
use App\Models\Concerns\LogsFleetActivity;
use Database\Factories\AddonFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An extra renters can add (Notion I2 addons). How the price adds up is rule 14.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $icon
 * @property int|null $price_cents
 * @property bool $tracks_units
 */
class Addon extends Model
{
    /** @use HasFactory<AddonFactory> */
    use HasFactory;

    use LogsFleetActivity;
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'max_charge_cents' => 'integer',
            'tracks_units' => 'boolean',
            'taxable' => 'boolean',
            'shown_online' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<AddonUnit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(AddonUnit::class)->orderBy('id');
    }

    public function availableUnits(): int
    {
        return $this->units()->where('status', AddonUnitStatus::Available->value)->count();
    }

    /** "$12.00 / day": the unit comes from rule 14 once it is decided. */
    public function priceLine(): ?string
    {
        if ($this->price_cents === null) {
            return null;
        }

        $per = match (app(Policy::class)->get('booking.addon_pricing')) {
            'per_day', 'per_day_capped' => ' / day',
            'per_trip' => ' / trip',
            default => '',
        };

        return '$'.number_format($this->price_cents / 100, 2).$per;
    }

    /** Violet "Price to be confirmed" until the price is set and rule 14 is approved. */
    public function priceIsConfirmed(): bool
    {
        return $this->price_cents !== null && app(Policy::class)->isApproved('booking.addon_pricing');
    }
}
