<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $reservation_id
 * @property string $parking
 * @property string $key_spot
 * @property string|null $key_code
 * @property int $recorded_by
 * @property Carbon $recorded_at
 */
class AirportHandoff extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['key_code' => 'encrypted', 'recorded_at' => 'datetime'];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
