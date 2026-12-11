<?php

namespace App\Domain\Agency;

use App\Domain\Site\Seo\LandingPages;
use App\Domain\Site\Seo\Posts;
use App\Models\Post;
use Illuminate\Support\Str;

/**
 * Internal-link suggestions for guides and pages (Agency › Content): a site page whose words appear in the
 * text but is not linked yet. Also the "Related" list under a published guide.
 */
final class InternalLinks
{
    public function __construct(private readonly LandingPages $landing, private readonly Posts $posts) {}

    /** @return list<array{label: string, url: string, path: string, words: list<string>}> */
    public function targets(?Post $except = null): array
    {
        $t = [];
        foreach ($this->landing->carSlugs() as $slug) {
            $car = LandingPages::CARS[$slug];
            $t[] = $this->target($car['label'], route('cars.show', $slug), [$car['noun'], $car['label']]);
        }
        foreach ($this->landing->placeSlugs() as $slug) {
            $name = LandingPages::PLACES[$slug]['name'];
            $words = [$name];
            if (preg_match('/\((\w{3})\)/', $name, $m)) {
                $words[] = $m[1];
                $words[] = trim(Str::before($name, ' ('));
            }
            $t[] = $this->target($name, route('locations.show', $slug), $words);
        }
        $t[] = $this->target('Delivery & pickup', route('delivery'), ['delivery', 'deliver', 'drop-off', 'hotel']);
        $t[] = $this->target('How it works', route('how-it-works'), ['how it works', 'upload your license', 'sign online']);
        $t[] = $this->target('FAQ', route('faq'), ['deposit', 'minimum age', 'debit card', 'insurance']);
        $t[] = $this->target('Book a car', route('book'), ['book online', 'book a car', 'reserve']);
        $t[] = $this->target('Contact', route('contact'), ['call or text', 'office hours', 'directions']);
        $t[] = $this->target('Cancellation', route('legal', 'cancellation'), ['cancel', 'cancellation', 'refund']);
        foreach ($this->posts->published() as $post) {
            if ($except && $post->is($except)) {
                continue;
            }
            $t[] = $this->target($post->title, $post->url(), array_filter([$post->target_keyword, $post->title]));
        }

        return $t;
    }

    /**
     * @return list<array{label: string, url: string, path: string, word: string}> pages whose words appear in the
     *                                                                             text but are not linked yet
     */
    public function suggest(string $markdown, ?Post $post = null): array
    {
        $text = mb_strtolower(strip_tags(Str::markdown($markdown)));
        $out = [];
        foreach ($this->targets($post) as $target) {
            if (str_contains($markdown, '('.$target['url'].')') || str_contains($markdown, '('.$target['path'].')')) {
                continue;
            }
            foreach ($target['words'] as $word) {
                if ($word !== '' && preg_match('/\b'.preg_quote(mb_strtolower($word), '/').'\b/u', $text)) {
                    $out[] = ['label' => $target['label'], 'url' => $target['url'], 'path' => $target['path'], 'word' => $word];
                    break;
                }
            }
        }

        return $out;
    }

    /** @return list<array{label: string, url: string}> up to 4 pages for "Related" under a published post */
    public function related(Post $post): array
    {
        $found = array_map(fn ($s) => ['label' => $s['label'], 'url' => $s['url']], $this->suggest((string) $post->body.' '.$post->answer, $post));
        if (count($found) < 2) {
            $found[] = ['label' => 'Book a car', 'url' => route('book')];
            $found[] = ['label' => 'FAQ', 'url' => route('faq')];
        }

        return array_slice(array_values(array_unique($found, SORT_REGULAR)), 0, 4);
    }

    /**
     * @param  list<string>  $words
     * @return array{label: string, url: string, path: string, words: list<string>}
     */
    private function target(string $label, string $url, array $words): array
    {
        return ['label' => $label, 'url' => $url, 'path' => '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/'), 'words' => array_values(array_unique($words))];
    }
}
