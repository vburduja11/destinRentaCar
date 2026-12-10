<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A charge line on a booking outside the paid quote: return charges now, extensions and adjustments later.
 *
 * @property int $id
 * @property int $reservation_id
 * @property string $kind
 * @property string $stage
 * @property string $label
 * @property int $quantity
 * @property int $amount_cents
 * @property int|null $inspection_id
 * @property string|null $source_key
 * @property int|null $created_by
 */
class ReservationLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'quantity' => 'integer'];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<Inspection, $this> */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }
}
