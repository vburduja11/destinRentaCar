<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Agency › Redirects: an old path sent to a new URL (301 permanent or 302 temporary), with a hit count.
 *
 * @property string $from_path
 * @property string $to_url
 * @property int $status
 * @property int $hits
 * @property Carbon|null $last_hit_at
 */
class Redirect extends Model
{
    use LogsActivity;

    protected $fillable = ['from_path', 'to_url', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['status' => 'integer', 'hits' => 'integer', 'last_hit_at' => 'datetime'];
    }

    /** "/Old-Page/?x=1" → "/old-page": what redirects are matched on. */
    public static function normalise(string $path): string
    {
        $path = '/'.trim((string) parse_url($path, PHP_URL_PATH), '/');

        return mb_strtolower($path);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->useLogName('seo');
    }
}
