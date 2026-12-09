<?php

namespace App\Models;

use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $key
 * @property mixed $value
 * @property SettingStatus $status
 * @property int|null $policy_number
 * @property int|null $updated_by
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 */
class Setting extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'value' => 'json',
            'status' => SettingStatus::class,
            'approved_at' => 'datetime',
            'policy_number' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(Policy::class)->flush());
        static::deleted(fn () => app(Policy::class)->flush());
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['value', 'status'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
