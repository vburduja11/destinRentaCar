<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Office hours for one weekday, Central Time (0 = Sunday). No rows at all means "Call anytime".
 *
 * @property int $weekday
 * @property bool $is_closed
 * @property string|null $opens_at
 * @property string|null $closes_at
 */
class BusinessHour extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['weekday' => 'integer', 'is_closed' => 'boolean'];
    }
}
