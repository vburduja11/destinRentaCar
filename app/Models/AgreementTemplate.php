<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One version of the rental terms (Markdown with {placeholders} for rule values). Versions are never edited:
 * a change is saved as the next version, which the owner approves (rule wording "Needs client approval").
 *
 * @property int $id
 * @property int $version
 * @property string $body
 * @property int|null $created_by
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 */
class AgreementTemplate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'approved_at' => 'datetime'];
    }

    public static function latestVersion(): ?self
    {
        return self::query()->orderByDesc('version')->first();
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    /** "Version 1 · Needs client approval" or "Version 2 · Approved". */
    public function statusLine(): string
    {
        return 'Version '.$this->version.' · '.($this->isApproved() ? 'Approved' : 'Needs client approval');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
