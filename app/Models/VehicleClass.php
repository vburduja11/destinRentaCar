<?php

namespace App\Models;

use App\Domain\Fleet\VehicleCategory;
use App\Models\Concerns\LogsFleetActivity;
use Database\Factories\VehicleClassFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * What customers book, e.g. "Toyota Camry or Similar" (Notion I2). Rates per car (hub, Dec 9).
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $make
 * @property VehicleCategory $category
 * @property bool $or_similar
 * @property int|null $seats
 * @property int|null $daily_rate_cents
 * @property int|null $weekly_rate_cents
 * @property int|null $deposit_cents
 * @property string|null $image_path
 */
class VehicleClass extends Model
{
    /** @use HasFactory<VehicleClassFactory> */
    use HasFactory;

    use LogsFleetActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'category' => VehicleCategory::class,
            'or_similar' => 'boolean',
            'is_active' => 'boolean',
            'shown_online' => 'boolean',
            'seats' => 'integer',
            'doors' => 'integer',
            'daily_rate_cents' => 'integer',
            'weekly_rate_cents' => 'integer',
            'deposit_cents' => 'integer',
        ];
    }

    /** @return HasMany<Vehicle, $this> */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function displayName(): string
    {
        return $this->name.($this->or_similar ? ' or Similar' : '');
    }

    /** Bundled photos live under public/images, uploads on the public disk. */
    /** The photo's path under public/ when it ships with the site (so an AVIF copy can sit beside it). */
    public function photoPath(): ?string
    {
        $path = (string) $this->image_path;

        return str_starts_with($path, 'images/') && is_file(public_path($path)) ? $path : null;
    }

    /** Alt text for the car photo: "Ford Mustang sport car rental in Destin, FL". */
    public function photoAlt(): string
    {
        $type = $this->category->singular();

        return $this->name.' '.($type === 'SUV' ? $type : strtolower($type)).' rental in Destin, FL';
    }

    public function imageUrl(): ?string
    {
        return self::urlFor($this->image_path);
    }

    /** Maker logo from Figma (Brand mark/*), if we have one for this make. */
    public function makeLogoUrl(): ?string
    {
        $file = 'images/makes/'.Str::slug((string) $this->make).'.svg';

        return $this->make && is_file(public_path($file)) ? asset($file) : null;
    }

    public static function urlFor(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return str_starts_with($path, 'images/') ? asset($path) : Storage::disk('public')->url($path);
    }
}
