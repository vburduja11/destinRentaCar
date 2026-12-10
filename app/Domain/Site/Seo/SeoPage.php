<?php

namespace App\Domain\Site\Seo;

/** What one public page tells search engines and link previews. */
final class SeoPage
{
    /**
     * @param  list<array{0: string, 1: string}>  $breadcrumbs  [name, url], home first, this page last
     * @param  list<array<string, mixed>>  $schemas  page-specific JSON-LD nodes
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly string $description,
        public readonly string $canonical,
        public readonly array $breadcrumbs = [],
        public readonly array $schemas = [],
    ) {}

    /** 1200×630 share card made by scripts/share-images.mjs; the home card stands in until it exists. */
    public function image(): string
    {
        $path = "images/og/{$this->key}.jpg";

        return asset(is_file(public_path($path)) ? $path : 'images/og/home.jpg');
    }
}
