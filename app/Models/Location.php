<?php

namespace App\Models;

use App\Domain\Delivery\LocationFeeType;
use App\Domain\Delivery\LocationType;
use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Models\Concerns\LogsFleetActivity;
use Illuminate\Database\Eloquent\Model;

/**
 * Pickup and return place (Notion I2 locations). Destin: office + VPS/ECP/DTS airports (hub, Dec 9).
 *
 * @property string|null $code
 * @property LocationType $type
 * @property string $name
 * @property LocationFeeType $fee_type
 * @property int|null $delivery_fee_cents
 * @property int|null $collection_fee_cents
 */
class Location extends Model
{
    use LogsFleetActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => LocationType::class,
            'fee_type' => LocationFeeType::class,
            'delivery_fee_cents' => 'integer',
            'collection_fee_cents' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** Fee to bring the car here. Airports use rule 15's airport fee unless the place sets its own. */
    public function deliveryFeeCents(): ?int
    {
        return match ($this->fee_type) {
            LocationFeeType::Free => 0,
            LocationFeeType::Flat => $this->delivery_fee_cents ?? $this->ruleAirportFee(),
            default => null, // zone and quote are worked out per address (Phase 4)
        };
    }

    /** Variant for <x-policy-label>, or null when the fee is settled. */
    public function feeStatusLabel(): ?string
    {
        if ($this->fee_type === LocationFeeType::Free
            || ($this->fee_type === LocationFeeType::Flat && $this->delivery_fee_cents !== null)) {
            return null;
        }

        return match (app(Policy::class)->ruleStatus(15)) {
            SettingStatus::Approved => null,
            SettingStatus::NotConfigured => 'not_configured',
            default => 'needs_approval',
        };
    }

    /** Website title (Figma 276:436): "Our office", "VPS airport". */
    public function siteTitle(): string
    {
        return $this->type === LocationType::Airport ? strtoupper((string) $this->code).' airport' : $this->name;
    }

    /** Website subtitle: the airport's full name, or the office address. */
    public function siteSubtitle(): string
    {
        if ($this->type === LocationType::Office) {
            return app(BusinessIdentity::class)->addressOneLine();
        }

        $parts = explode(' · ', $this->name, 2);

        return $parts[1] ?? $this->name;
    }

    private function ruleAirportFee(): ?int
    {
        $fee = app(Policy::class)->get('delivery.airport_fee_cents');

        return is_int($fee) ? $fee : null;
    }
}
