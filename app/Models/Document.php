<?php

namespace App\Models;

use App\Domain\Documents\DocumentKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * An issued PDF, one row per version.
 *
 * @property int $id
 * @property int $reservation_id
 * @property DocumentKind $kind
 * @property string $number
 * @property int $version
 * @property string|null $source_type
 * @property int|null $source_id
 * @property string $path
 * @property int $size
 * @property string $sha256
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property-read Reservation $reservation
 */
class Document extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['kind' => DocumentKind::class, 'version' => 'integer', 'size' => 'integer'];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function fileName(): string
    {
        return $this->kind->slug().'-'.$this->number.($this->version > 1 ? '-v'.$this->version : '').'.pdf';
    }
}
