<?php

namespace App\Models;

use App\Domain\Inspections\InspectionChecklist;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A damage marker on one side of the diagram (x, y in % of the drawing). On a return, damage already
 * marked at pickup is copied over with carried_from_id, so only new damage is charged.
 *
 * @property int $id
 * @property int $inspection_id
 * @property int $number
 * @property string $side
 * @property float $x
 * @property float $y
 * @property string $kind
 * @property string|null $part
 * @property string|null $note
 * @property int|null $cost_cents
 * @property int|null $carried_from_id
 */
class InspectionDamage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['x' => 'float', 'y' => 'float', 'number' => 'integer', 'cost_cents' => 'integer'];
    }

    /** @return BelongsTo<Inspection, $this> */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    /** @return HasMany<InspectionPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(InspectionPhoto::class);
    }

    public function isNew(): bool
    {
        return $this->carried_from_id === null;
    }

    /** "Scratch · Left rear bumper" */
    public function label(): string
    {
        return (InspectionChecklist::DAMAGE_KINDS[$this->kind] ?? ucfirst($this->kind)).' · '.($this->part ?: InspectionChecklist::SIDES[$this->side] ?? $this->side);
    }
}
