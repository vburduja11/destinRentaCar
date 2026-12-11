<?php

namespace App\Models;

use App\Observers\PostObserver;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Agency › Content: a guide (/guides/{slug}) or a content page (/{slug}). Markdown body, FAQ blocks, a real
 * author, and published/updated dates. Draft until published_at is set and in the past.
 *
 * @property string $type
 * @property string $title
 * @property string $slug
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property string|null $answer
 * @property string|null $body
 * @property list<array{question?: string|null, answer?: string|null}>|null $faqs
 * @property int|null $author_id
 * @property string|null $target_keyword
 * @property Carbon|null $published_at
 * @property Carbon|null $content_updated_at
 * @property-read Author|null $author
 */
#[ObservedBy(PostObserver::class)]
class Post extends Model
{
    use LogsActivity;

    public const GUIDE = 'guide';

    public const PAGE = 'page';

    protected $fillable = ['type', 'title', 'slug', 'meta_title', 'meta_description', 'answer', 'body', 'faqs', 'author_id', 'target_keyword', 'published_at', 'content_updated_at', 'updated_by'];

    protected function casts(): array
    {
        return ['faqs' => 'array', 'published_at' => 'datetime', 'content_updated_at' => 'datetime'];
    }

    /** @return BelongsTo<Author, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    /** @param  Builder<Post>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->published_at->lte(now());
    }

    public function url(): string
    {
        return $this->type === self::PAGE ? route('content.show', $this->slug) : route('guides.show', $this->slug);
    }

    /** The date shown as "Last updated" and used as dateModified / lastmod. */
    public function updatedDate(): CarbonInterface
    {
        return $this->content_updated_at ?? $this->published_at ?? $this->updated_at ?? now();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['type', 'title', 'slug', 'meta_title', 'meta_description', 'author_id', 'published_at'])->logOnlyDirty()->useLogName('seo');
    }
}
