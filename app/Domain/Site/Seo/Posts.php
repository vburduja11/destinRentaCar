<?php

namespace App\Domain\Site\Seo;

use App\Domain\Settings\BusinessIdentity;
use App\Models\Author;
use App\Models\Post;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Guides (/guides/{slug}), content pages (/{slug}) and author pages (/authors/{slug}) for search: title,
 * description, breadcrumbs and Article + FAQPage + Person schema. Only published posts are public.
 */
final class Posts
{
    private const KEY = '_drc_posts';

    public function __construct(private readonly BusinessIdentity $business) {}

    /** @return Collection<int, Post> */
    public function published(?string $type = null): Collection
    {
        $attributes = request()->attributes;
        if (! $attributes->has(self::KEY)) {
            $attributes->set(self::KEY, rescue(fn () => Post::query()->published()->with('author')->orderByDesc('published_at')->get(), new Collection, report: false));
        }
        /** @var Collection<int, Post> $all */
        $all = $attributes->get(self::KEY);

        return $type === null ? $all : $all->where('type', $type)->values();
    }

    public function flush(): void
    {
        request()->attributes->remove(self::KEY);
    }

    /** @return list<SeoPage> */
    public function seoPages(): array
    {
        $pages = [];
        if ($this->published(Post::GUIDE)->isNotEmpty()) {
            $pages[] = $this->seoPage('guides.index');
        }
        foreach ($this->published() as $post) {
            $pages[] = $this->forPost($post);
        }
        foreach ($this->published()->pluck('author')->filter()->unique('id') as $author) {
            $pages[] = $this->forAuthor($author);
        }

        return array_values(array_filter($pages));
    }

    public function seoPage(string $routeName, mixed $slug = null): ?SeoPage
    {
        return match ($routeName) {
            'guides.index' => $this->make('guides', 'Destin Travel & Car Rental Guides', route('guides.index'), [['Guides', route('guides.index')]],
                'Local guides from '.$this->business->name().': airports, beach towns, golf carts, vans and getting around the Emerald Coast.'),
            'guides.show', 'content.show' => ($post = $this->published()->first(fn (Post $p) => $p->slug === (string) $slug && $p->type === ($routeName === 'guides.show' ? Post::GUIDE : Post::PAGE))) ? $this->forPost($post) : null,
            'authors.show' => ($a = $this->published()->pluck('author')->filter()->firstWhere('slug', (string) $slug)) ? $this->forAuthor($a) : null,
            default => null,
        };
    }

    public function forPost(Post $post): SeoPage
    {
        $crumbs = $post->type === Post::GUIDE ? [['Guides', route('guides.index')], [$post->title, $post->url()]] : [[$post->title, $post->url()]];
        $schemas = [$this->article($post)];
        if ($faq = $this->faqPage($post)) {
            $schemas[] = $faq;
        }

        return $this->make("post-{$post->slug}", $post->meta_title ?: $post->title, $post->url(), $crumbs,
            $post->meta_description ?: Str::squish(strip_tags(Str::markdown((string) ($post->answer ?: Str::limit((string) $post->body, 300))))), $schemas,
            exactTitle: filled($post->meta_title), updated: $post->updatedDate());
    }

    public function forAuthor(Author $author): SeoPage
    {
        return $this->make("author-{$author->slug}", $author->name.($author->job_title ? ', '.$author->job_title : ''), $author->url(),
            [['Guides', route('guides.index')], [$author->name, $author->url()]],
            Str::squish(strip_tags((string) ($author->bio ?: "{$author->name} writes local guides for {$this->business->name()}."))),
            [$this->person($author) + ['@context' => 'https://schema.org']]);
    }

    /** @return array<string, mixed> */
    public function article(Post $post): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => Str::limit($post->title, 110, ''),
            'description' => $post->meta_description ?: null,
            'mainEntityOfPage' => $post->url(),
            'datePublished' => $post->published_at?->toIso8601String(),
            'dateModified' => $post->updatedDate()->toIso8601String(),
            'author' => $post->author ? $this->person($post->author) : ['@id' => url('/').'#organization'],
            'publisher' => ['@id' => url('/').'#organization'],
            'inLanguage' => 'en-US',
        ]);
    }

    /** @return array<string, mixed>|null */
    public function faqPage(Post $post): ?array
    {
        $faqs = collect($post->faqs ?? [])->filter(fn ($f) => filled($f['question'] ?? null) && filled($f['answer'] ?? null))->values();

        return $faqs->isEmpty() ? null : [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $faqs->map(fn ($f) => ['@type' => 'Question', 'name' => $f['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['answer']]])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function person(Author $author): array
    {
        return array_filter([
            '@type' => 'Person',
            '@id' => $author->url().'#person',
            'name' => $author->name,
            'jobTitle' => $author->job_title,
            'url' => $author->url(),
            'image' => $author->photoUrl(),
            'worksFor' => ['@id' => url('/').'#organization'],
            'sameAs' => array_values(array_filter($author->same_as ?? [], fn ($u) => filter_var($u, FILTER_VALIDATE_URL))) ?: null,
        ]);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $crumbs
     * @param  list<array<string, mixed>>  $schemas
     */
    private function make(string $key, string $title, string $url, array $crumbs, string $description, array $schemas = [], bool $exactTitle = false, ?\DateTimeInterface $updated = null): SeoPage
    {
        $brand = $this->business->name();
        $full = $exactTitle ? $title : (mb_strlen("{$title} · {$brand}") <= 60 ? "{$title} · {$brand}" : Str::limit($title, 59, '…'));
        $description = PublicPages::trimDescription($description);

        return new SeoPage($key, $full, $description, $url, [[$brand, url('/')], ...$crumbs], $schemas, defaultTitle: $full, defaultDescription: $description, url: $url, updated: $updated);
    }
}
