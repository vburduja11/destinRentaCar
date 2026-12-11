<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Agency › Redirects › 404 log: a path people (or links elsewhere) asked for that does not exist.
 *
 * @property string $path
 * @property int $hits
 * @property string|null $referrer
 * @property Carbon|null $first_seen_at
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $ignored_at
 */
class NotFoundHit extends Model
{
    public $timestamps = false;

    protected $fillable = ['path', 'hits', 'referrer', 'first_seen_at', 'last_seen_at', 'ignored_at'];

    protected function casts(): array
    {
        return ['hits' => 'integer', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'ignored_at' => 'datetime'];
    }
}
