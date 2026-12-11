<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Agency › Page SEO: one public page's hand-written title, description, share image, canonical, noindex, H1 and
 * intro. Every empty field falls back to the generated default.
 *
 * @property string $page_key
 * @property string|null $title
 * @property string|null $description
 * @property string|null $og_image
 * @property string|null $canonical
 * @property bool $noindex
 * @property string|null $h1
 * @property string|null $intro
 */
class SeoOverride extends Model
{
    use LogsActivity;

    protected $fillable = ['page_key', 'title', 'description', 'og_image', 'canonical', 'noindex', 'h1', 'intro', 'updated_by'];

    protected function casts(): array
    {
        return ['noindex' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->useLogName('seo');
    }
}
