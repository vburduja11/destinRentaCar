<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/**
 * A WebP photo from an inspection (dashboard or damage), on the private "inspections" disk.
 *
 * @property int $id
 * @property string $public_id
 * @property int $inspection_id
 * @property int|null $inspection_damage_id
 * @property string $kind
 * @property string $path
 * @property int $size
 * @property int $width
 * @property int $height
 */
class InspectionPhoto extends Model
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

    /** @return BelongsTo<Inspection, $this> */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    /** A short-lived signed link for staff (30 minutes). */
    public function url(): string
    {
        return URL::temporarySignedRoute('admin.inspection-photo', now()->addMinutes(30), ['photo' => $this->public_id]);
    }
}
