<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A license or insurance card photo: WebP, encrypted, on the private "licenses" disk (spec §11).
 *
 * @property int $id
 * @property string $public_id
 * @property int $driver_id
 * @property string $kind
 * @property string $path
 * @property int $size
 * @property int $width
 * @property int $height
 */
class LicenseImage extends Model
{
    use HasUlids;

    protected $guarded = ['id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** @return HasMany<LicenseImageView, $this> */
    public function views(): HasMany
    {
        return $this->hasMany(LicenseImageView::class);
    }

    /** "drivers-license.webp", as staff see it (the stored name is random). */
    public function displayName(): string
    {
        return $this->kind === 'license' ? 'drivers-license.webp' : 'insurance-card.webp';
    }
}
