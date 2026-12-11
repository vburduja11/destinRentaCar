<?php

namespace App\Domain\Site\Seo;

/** What one public page tells search engines and link previews. */
final class SeoPage
{
    /**
     * @param  list<array{0: string, 1: string}>  $breadcrumbs  [name, url], home first, this page last
     * @param  list<array<string, mixed>>  $schemas  page-specific JSON-LD nodes
     * @param  string|null  $h1  Agency override of the visible heading (null = the page's own)
     * @param  string|null  $intro  Agency override of the direct answer at the top (null = generated)
     * @param  string|null  $ogImage  Agency override of the share card (absolute URL or a path under public/)
     * @param  string|null  $defaultTitle  the generated title, before any override (for the admin preview)
     * @param  \DateTimeInterface|null  $updated  when this page's own content last changed (guides); null = the site's date
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly string $description,
        public readonly string $canonical,
        public readonly array $breadcrumbs = [],
        public readonly array $schemas = [],
        public readonly bool $noindex = false,
        public readonly ?string $h1 = null,
        public readonly ?string $intro = null,
        public readonly ?string $ogImage = null,
        public readonly ?string $defaultTitle = null,
        public readonly ?string $defaultDescription = null,
        public readonly ?string $url = null,
        public readonly ?\DateTimeInterface $updated = null,
    ) {}

    /** 1200×630 share card made by scripts/share-images.mjs; the home card stands in until it exists. */
    public function image(): string
    {
        if ($this->ogImage) {
            return str_starts_with($this->ogImage, 'http') ? $this->ogImage : asset(ltrim($this->ogImage, '/'));
        }
        $path = "images/og/{$this->key}.jpg";

        return asset(is_file(public_path($path)) ? $path : 'images/og/home.jpg');
    }

    /** The page's own address (canonical may point elsewhere after an override). */
    public function address(): string
    {
        return $this->url ?? $this->canonical;
    }
}
