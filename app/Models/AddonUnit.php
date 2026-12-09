<?php

namespace App\Models;

use App\Domain\Extras\AddonUnitStatus;
use App\Models\Concerns\LogsFleetActivity;
use Database\Factories\AddonUnitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One physical extra, e.g. "Seat #3" (Notion I2 addon_units).
 *
 * @property string $label
 * @property string|null $kind
 * @property AddonUnitStatus $status
 * @property Carbon|null $expires_on
 */
class AddonUnit extends Model
{
    /** @use HasFactory<AddonUnitFactory> */
    use HasFactory;

    use LogsFleetActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => AddonUnitStatus::class, 'expires_on' => 'date'];
    }

    /** @return BelongsTo<Addon, $this> */
    public function addon(): BelongsTo
    {
        return $this->belongsTo(Addon::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->endOfMonth()->isPast();
    }
}
