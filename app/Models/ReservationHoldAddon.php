<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $addon_id
 * @property int $quantity
 */
class ReservationHoldAddon extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    /** @return BelongsTo<Addon, $this> */
    public function addon(): BelongsTo
    {
        return $this->belongsTo(Addon::class);
    }

    /** @return BelongsTo<ReservationHold, $this> */
    public function hold(): BelongsTo
    {
        return $this->belongsTo(ReservationHold::class, 'reservation_hold_id');
    }
}
