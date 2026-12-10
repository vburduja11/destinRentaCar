<?php

namespace App\Models;

use App\Domain\Emails\EmailKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $reservation_id
 * @property EmailKind $kind
 * @property string $to
 * @property string $subject
 * @property string $html
 * @property list<string>|null $attachments
 * @property string|null $dedupe_key
 * @property string $status
 * @property string|null $error
 * @property int|null $sent_by
 * @property Carbon $created_at
 */
class EmailLog extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['kind' => EmailKind::class, 'attachments' => 'array'];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }
}
