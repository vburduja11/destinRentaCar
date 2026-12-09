<?php

namespace App\Models;

use App\Models\Concerns\LogsFleetActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Delivery ring around the office, by straight-line miles (Notion I2). Fees are rule 15 territory:
 * empty until the owner sets them.
 *
 * @property string $name
 * @property string $min_miles
 * @property string $max_miles
 * @property int|null $delivery_fee_cents
 * @property int|null $collection_fee_cents
 */
class DeliveryZone extends Model
{
    use LogsFleetActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'min_miles' => 'decimal:2',
            'max_miles' => 'decimal:2',
            'delivery_fee_cents' => 'integer',
            'collection_fee_cents' => 'integer',
            'after_hours_fee_cents' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<DeliveryZoneZip, $this> */
    public function zips(): HasMany
    {
        return $this->hasMany(DeliveryZoneZip::class);
    }
}
