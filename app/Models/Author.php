<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A real person who writes guides (E-E-A-T): their bio page is /authors/{slug}. Never a made-up name.
 *
 * @property string $name
 * @property string $slug
 * @property string|null $job_title
 * @property string|null $bio
 * @property string|null $photo_path
 * @property list<string>|null $same_as
 */
class Author extends Model
{
    use LogsActivity;

    protected $fillable = ['name', 'slug', 'job_title', 'bio', 'photo_path', 'same_as'];

    protected function casts(): array
    {
        return ['same_as' => 'array'];
    }

    /** @return HasMany<Post, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function url(): string
    {
        return route('authors.show', $this->slug);
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? asset('storage/'.$this->photo_path) : null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->useLogName('seo');
    }
}
