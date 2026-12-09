<?php

namespace App\Models;

use App\Domain\Fleet\VehicleCostType;
use App\Models\Concerns\LogsFleetActivity;
use Database\Factories\VehicleCostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property VehicleCostType $type
 * @property int $amount_cents
 * @property Carbon $incurred_on
 * @property string|null $vendor
 * @property string|null $notes
 * @property-read User|null $creator
 */
class VehicleCost extends Model
{
    /** @use HasFactory<VehicleCostFactory> */
    use HasFactory;

    use LogsFleetActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['type' => VehicleCostType::class, 'incurred_on' => 'date', 'amount_cents' => 'integer'];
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
