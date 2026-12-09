<?php

namespace App\Models;

use App\Models\Concerns\LogsFleetActivity;
use Database\Factories\VehicleBlockFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Time a car can't be rented (service, repairs). Stored in UTC.
 *
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string $reason
 * @property-read User|null $creator
 */
class VehicleBlock extends Model
{
    /** @use HasFactory<VehicleBlockFactory> */
    use HasFactory;

    use LogsFleetActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
