<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One real-visitor Core Web Vitals sample (LCP ms, CLS score, INP ms).
 *
 * @property string $path
 * @property string $metric
 * @property float $value
 * @property string $device
 */
class WebVital extends Model
{
    public $timestamps = false;

    protected $fillable = ['day', 'path', 'metric', 'value', 'device'];

    protected function casts(): array
    {
        return ['day' => 'date', 'value' => 'float'];
    }
}
