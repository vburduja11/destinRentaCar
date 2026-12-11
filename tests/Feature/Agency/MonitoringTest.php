<?php

use App\Domain\Agency\WeeklyReport;
use App\Filament\Clusters\Agency\Pages\AuditLog;
use App\Mail\StaffReport;
use App\Models\Author;
use App\Models\NotFoundHit;
use App\Models\Post;
use App\Models\Redirect;
use App\Models\WebVital;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/* SEO phase 2 · monitoring: real-visitor Web Vitals, page counts, sitemap, robots and the agency's weekly report. */

beforeEach(fn () => seedSite());

it('stores Web Vitals beacons and rejects junk', function () {
    $this->postJson('/_vitals', ['path' => '/Cars', 'metric' => 'LCP', 'value' => 1800, 'device' => 'mobile'])->assertNoContent();
    $this->postJson('/_vitals', ['path' => 'cars', 'metric' => 'FID', 'value' => -1, 'device' => 'tv'])->assertUnprocessable();

    expect(WebVital::query()->get(['path', 'metric', 'value', 'device'])->toArray())->toBe([['path' => '/cars', 'metric' => 'LCP', 'value' => 1800.0, 'device' => 'mobile']]);
});

it('counts visits to public pages, not bots, staff or noindex pages', function () {
    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone)')->get('/faq')->assertOk();
    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone)')->get('/faq')->assertOk();
    $this->withHeader('User-Agent', 'Googlebot/2.1')->get('/faq')->assertOk();
    $this->actingAs(owner())->withHeader('User-Agent', 'Mozilla/5.0')->get('/delivery')->assertOk();

    expect(DB::table('page_views')->pluck('views', 'path')->all())->toBe(['/faq' => 2]);
});

it('lists car photos and per-page dates in the sitemap, and the agency lines in robots.txt', function () {
    Post::create(['type' => Post::PAGE, 'title' => 'About us', 'slug' => 'about-us', 'body' => 'Hi.', 'published_at' => now()->subDays(3), 'updated_at_manual' => null]);
    setPolicy('seo.robots_extra', "User-agent: BadBot\nDisallow: /");

    $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($xml)->toContain('xmlns:image=')->toContain('<image:loc>')
        ->and(simplexml_load_string($xml))->not->toBeFalse()
        ->and($this->get('/robots.txt')->getContent())->toContain("# Added by the agency\nUser-agent: BadBot\nDisallow: /");
});

it('sends the weekly report to agency accounts only, with 404s, redirects, vitals and stale pages', function () {
    Mail::fake();
    $agency = agency();
    owner();
    NotFoundHit::create(['path' => '/old-deals', 'hits' => 7, 'first_seen_at' => now()->subDays(2), 'last_seen_at' => now()]);
    Redirect::create(['from_path' => '/specials', 'to_url' => '/cars', 'status' => 301]);
    foreach ([1500, 1900, 2600, 3000] as $ms) {
        WebVital::create(['day' => today(), 'path' => '/', 'metric' => 'LCP', 'value' => $ms, 'device' => 'mobile']);
    }
    $author = Author::create(['name' => 'Sam R. Ortiz', 'slug' => 'sam-r-ortiz']);
    $old = Post::create(['type' => Post::GUIDE, 'title' => 'Old guide', 'slug' => 'old-guide', 'body' => 'Old.', 'author_id' => $author->id, 'published_at' => now()->subYear()]);
    $old->forceFill(['updated_at' => now()->subYear()])->saveQuietly();

    $this->artisan('agency:weekly-report')->expectsOutputToContain('sent to 1 agency account')->assertSuccessful();

    Mail::assertSent(StaffReport::class, 1);
    Mail::assertSent(StaffReport::class, function (StaffReport $m) use ($agency) {
        $text = collect($m->message->sections)->map(fn ($s) => $s[0].' '.collect($s[1])->flatten()->join(' '))->join(' | ');

        return $m->hasTo($agency->email) && str_contains($text, '/old-deals 7 hits') && str_contains($text, '/specials 301 → /cars')
            && str_contains($text, 'LCP 2,600 ms ✗ over the 2,000 ms budget (4 visits)') && str_contains($text, '/guides/old-guide (updated')
            && str_contains($text, 'Not enough data yet');
    });
});

it('sends nothing when there is no agency account', function () {
    Mail::fake();
    owner();
    expect(app(WeeklyReport::class)->send())->toBe(0);
    Mail::assertNothingSent();
});

it('shows the audit log to the agency', function () {
    $this->actingAs(agency());
    Redirect::create(['from_path' => '/x', 'to_url' => '/cars', 'status' => 301]);
    activity('seo')->log('Test entry for the audit log');

    Livewire::test(AuditLog::class)->assertOk()->assertSee('Test entry for the audit log');
});

it('also sends the report to the addresses in AGENCY_REPORT_TO', function () {
    Mail::fake();
    config(['admin.agency_report_to' => ['reports@example.com', 'not-an-email']]);

    expect(app(WeeklyReport::class)->send())->toBe(1);
    Mail::assertSent(StaffReport::class, fn (StaffReport $m) => $m->hasTo('reports@example.com'));
});

it('serves the dashboard feed only with the secret token', function () {
    $this->getJson('/agency-feed/seo.json')->assertNotFound();

    config(['admin.agency_feed_token' => str_repeat('a1', 16)]);
    NotFoundHit::create(['path' => '/old-deals', 'hits' => 3, 'first_seen_at' => now(), 'last_seen_at' => now()]);

    $this->getJson('/agency-feed/seo.json')->assertUnauthorized();
    $this->withToken('wrong')->getJson('/agency-feed/seo.json')->assertUnauthorized();
    $this->withToken(str_repeat('a1', 16))->getJson('/agency-feed/seo.json')->assertOk()
        ->assertJsonPath('not_found.0', ['/old-deals', '3 hits'])->assertJsonPath('budget.LCP', 2000)
        ->assertJsonStructure(['site', 'generated_at', 'health', 'redirects', 'no_traffic', 'vitals', 'stale', 'views_28_days']);
});
