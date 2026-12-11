<?php

use App\Domain\Agency\IndexNow;
use App\Domain\Agency\InternalLinks;
use App\Filament\Clusters\Agency\Resources\Posts\Pages\CreatePost;
use App\Jobs\PingIndexNow;
use App\Models\Author;
use App\Models\Post;
use Database\Seeders\GuideDraftsSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/* SEO phase 2 · Agency › Guides & pages: markdown, FAQ blocks, a real author, schema, sitemap, llms, IndexNow. */

beforeEach(fn () => seedSite());

function publishedGuide(array $attributes = []): Post
{
    $author = Author::create(['name' => 'Jordan A. Reyes', 'slug' => 'jordan-a-reyes', 'job_title' => 'Owner', 'bio' => 'Has rented cars on the Emerald Coast for years.']);

    return Post::create($attributes + [
        'type' => Post::GUIDE, 'title' => 'Renting at VPS', 'slug' => 'renting-at-vps', 'author_id' => $author->id,
        'answer' => 'Book online and one of our team gives you the keys at VPS.',
        'body' => "## How does VPS pickup work?\n\nPick VPS when you book.",
        'faqs' => [['question' => 'Is there a counter?', 'answer' => 'No, paperwork is online.']],
        'published_at' => now()->subDay(),
    ]);
}

it('keeps drafts off the site, the sitemap and llms.txt', function () {
    $this->seed(GuideDraftsSeeder::class);
    $this->seed(GuideDraftsSeeder::class); // never duplicates

    expect(Post::count())->toBe(3)->and(Post::whereNotNull('published_at')->count())->toBe(0)->and(Post::whereNotNull('author_id')->count())->toBe(0);
    $this->get('/guides/car-rental-destin-airport-vps')->assertNotFound();
    expect($this->get('/sitemap.xml')->getContent())->not->toContain('/guides/')
        ->and($this->get('/llms-full.txt')->getContent())->not->toContain('Renting a Car at Destin–Fort Walton Beach Airport');
});

it('publishes a guide with Article, FAQPage and BreadcrumbList schema, a real author and dates', function () {
    publishedGuide();

    $html = $this->get('/guides/renting-at-vps')->assertOk()->getContent();
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
    $types = collect($m[1])->map(fn ($j) => json_decode($j, true)['@type'] ?? null)->all();
    $article = collect($m[1])->map(fn ($j) => json_decode($j, true))->firstWhere('@type', 'Article');

    expect($types)->toContain('Article')->toContain('FAQPage')->toContain('BreadcrumbList')
        ->and($article['author']['name'])->toBe('Jordan A. Reyes')
        ->and($article['author']['url'])->toBe(route('authors.show', 'jordan-a-reyes'))
        ->and($article['datePublished'])->not->toBeNull()
        ->and($html)->toContain('How does VPS pickup work?')->toContain('Is there a counter?')->toContain('Last updated')
        ->toContain('Book online and one of our team gives you the keys at VPS.');

    $this->get('/authors/jordan-a-reyes')->assertOk()->assertSee('Has rented cars on the Emerald Coast')->assertSee('Renting at VPS');
    $this->get('/guides')->assertOk()->assertSee('Renting at VPS');
    expect($this->get('/sitemap.xml')->getContent())->toContain(route('guides.show', 'renting-at-vps'))->toContain(route('authors.show', 'jordan-a-reyes'))
        ->and($this->get('/llms-full.txt')->getContent())->toContain('## Renting at VPS')->toContain('Is there a counter? No, paperwork is online.')
        ->and($this->get('/llms.txt')->getContent())->toContain('[Renting at VPS]('.route('guides.show', 'renting-at-vps').')');
});

it('serves a content page at /{slug} without taking over real paths', function () {
    Post::create(['type' => Post::PAGE, 'title' => 'About us', 'slug' => 'about-us', 'body' => 'We are a family business.', 'published_at' => now()->subHour()]);

    $this->get('/about-us')->assertOk()->assertSee('We are a family business.');
    $this->get('/guides/about-us')->assertNotFound();
    $this->get('/faq')->assertOk()->assertSee('Help center');
});

it('pings IndexNow when a guide is published or changed, only once the key is set', function () {
    Bus::fake([PingIndexNow::class]);
    publishedGuide();
    Bus::assertNotDispatched(PingIndexNow::class);

    setPolicy('seo.indexnow_key', 'a1b2c3d4e5f6a7b8');
    $post = Post::first();
    $post->update(['body' => $post->body."\n\nMore."]);
    Bus::assertDispatched(PingIndexNow::class, fn ($job) => in_array(route('guides.show', 'renting-at-vps'), $job->urls, true) && in_array(url('/sitemap.xml'), $job->urls, true));

    $this->get('/indexnow-key.txt')->assertOk()->assertSee('a1b2c3d4e5f6a7b8');
});

it('sends the URLs to the IndexNow endpoint with the key file location', function () {
    Http::fake(['api.indexnow.org/*' => Http::response('', 202)]);
    setPolicy('seo.indexnow_key', 'a1b2c3d4e5f6a7b8');

    (new PingIndexNow([url('/guides/x'), 'https://elsewhere.example.com/y']))->handle(app(IndexNow::class));

    Http::assertSent(fn ($r) => $r->url() === 'https://api.indexnow.org/indexnow' && $r['key'] === 'a1b2c3d4e5f6a7b8'
        && $r['keyLocation'] === route('indexnow.key') && $r['urlList'] === [url('/guides/x')]);
});

it('needs a real author before a guide is published, and suggests internal links', function () {
    $this->actingAs(agency());
    Livewire::test(CreatePost::class)
        ->fillForm(['type' => Post::GUIDE, 'title' => 'Golf carts on 30A', 'slug' => 'golf-carts-on-30a', 'body' => 'Rent a golf cart for 30A.', 'published_at' => now()->subMinute()])
        ->call('create')->assertHasFormErrors(['author_id' => 'required']);

    $found = collect(app(InternalLinks::class)->suggest('Rent a golf cart and see our delivery options. Already linked: [FAQ](/faq) about the deposit.'));
    expect($found->pluck('path')->all())->toContain('/cars/golf-cart-rental')->toContain('/delivery')->not->toContain('/faq');
});
