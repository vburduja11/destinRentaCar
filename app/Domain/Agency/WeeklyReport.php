<?php

namespace App\Domain\Agency;

use App\Domain\Emails\EmailMessage;
use App\Domain\Site\Seo\PublicPages;
use App\Domain\Site\Seo\SeoHealth;
use App\Enums\StaffRole;
use App\Mail\StaffReport;
use App\Models\NotFoundHit;
use App\Models\Post;
use App\Models\Redirect;
use App\Models\User;
use App\Models\WebVital;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * The agency's weekly SEO email (never the owner): SEO health issues, 404s, new redirects, pages without
 * traffic, real-visitor Core Web Vitals against the budget, and pages not updated for 6 months.
 */
final class WeeklyReport
{
    /** Core Web Vitals budget (mobile, 75th percentile): LCP ms, CLS, INP ms. */
    public const BUDGET = ['LCP' => 2000.0, 'CLS' => 0.05, 'INP' => 200.0];

    public function __construct(private readonly SeoHealth $health, private readonly PublicPages $pages) {}

    /** @return array{health: list<string>, not_found: list<array{0: string, 1: string}>, redirects: list<array{0: string, 1: string}>, no_traffic: list<string>|null, vitals: list<array{0: string, 1: string}>, stale: list<string>} */
    public function data(): array
    {
        $since = now()->subDays(7);
        $last = $this->health->last();
        $health = collect($last['pages'] ?? [])->flatMap(fn ($p) => array_map(fn ($i) => (parse_url($p['url'], PHP_URL_PATH) ?: '/').': '.$i, $p['issues']))
            ->merge(NapCheck::issues($last['nap'] ?? []))->values()->all();

        return [
            'health' => $health,
            'not_found' => NotFoundHit::query()->whereNull('ignored_at')->where('last_seen_at', '>=', $since)->orderByDesc('hits')->limit(15)->get()
                ->map(fn (NotFoundHit $h) => [$h->path, $h->hits.' '.str('hit')->plural($h->hits)])->all(),
            'redirects' => Redirect::query()->where('created_at', '>=', $since)->latest()->limit(15)->get()
                ->map(fn (Redirect $r) => [$r->from_path, $r->status.' → '.$r->to_url])->all(),
            'no_traffic' => $this->noTraffic(),
            'vitals' => $this->vitals($since),
            'stale' => $this->stale(),
        ];
    }

    public function message(): EmailMessage
    {
        $d = $this->data();
        $count = count($d['health']) + count($d['not_found']);
        $rows = fn (array $lines) => array_map(fn ($l) => is_array($l) ? $l : ['•', $l], $lines);
        $sections = [
            ['SEO health ('.count($d['health']).')', $rows(array_slice($d['health'], 0, 15)) ?: [['Result', 'No problems found']]],
            ['404s this week ('.count($d['not_found']).')', $d['not_found'] ?: [['Result', 'None']]],
            ['New redirects ('.count($d['redirects']).')', $d['redirects'] ?: [['Result', 'None']]],
            ['Pages without traffic (28 days)', $d['no_traffic'] === null ? [['Result', 'Not enough data yet (counting started less than 28 days ago)']] : ($rows($d['no_traffic']) ?: [['Result', 'Every page had visitors']])],
            ['Core Web Vitals, real visitors on phones (75th percentile)', $d['vitals'] ?: [['Result', 'No visits measured this week']]],
            ['Not updated for 6 months', $rows($d['stale']) ?: [['Result', 'Everything is fresh']]],
        ];

        return new EmailMessage(
            subject: 'Weekly SEO report · '.($count === 0 ? 'all clear' : $count.' to look at'),
            eyebrow: 'Agency · weekly', heading: 'SEO this week',
            intro: 'Week ending '.now()->timezone('America/Chicago')->format('M j, Y').'. Fix 404s with a redirect, refresh old pages, and keep Core Web Vitals inside the budget.',
            buttonLabel: 'Open the Agency area', buttonUrl: url('/admin/agency/seo-health'),
            pill: $count === 0 ? 'All clear' : 'To review', tone: $count === 0 ? 'ok' : 'warn',
            sections: $sections,
        );
    }

    /** @return int how many agency users it went to */
    public function send(): int
    {
        $to = $this->recipients();
        if ($to === []) {
            return 0;
        }
        $message = $this->message();
        foreach ($to as $email) {
            Mail::to($email)->send(new StaffReport($message));
        }

        return count($to);
    }

    /** @return list<string> Agency accounts plus AGENCY_REPORT_TO (never the owner unless listed there). */
    public function recipients(): array
    {
        $accounts = User::query()->whereHas('roles', fn ($q) => $q->where('name', StaffRole::Agency->value))->where('is_active', true)->pluck('email')->filter()->all();
        $extra = array_filter((array) config('admin.agency_report_to'), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));

        return array_values(array_unique(array_map('strtolower', [...$accounts, ...$extra])));
    }

    /** @return array<string, mixed> The same numbers as the email, for the agency's own dashboard (JSON feed). */
    public function feed(): array
    {
        $last = $this->health->last();

        return [
            'site' => url('/'),
            'generated_at' => now()->toIso8601String(),
            'health_checked_at' => $last['checked_at'] ?? null,
            'budget' => self::BUDGET,
            'views_28_days' => (int) DB::table('page_views')->where('day', '>=', now()->subDays(28)->toDateString())->sum('views'),
        ] + $this->data();
    }

    /** @return list<string>|null indexable paths with no counted visit in 28 days; null until 28 days of counting */
    private function noTraffic(): ?array
    {
        $first = DB::table('page_views')->min('day');
        if ($first === null || CarbonImmutable::parse($first)->gt(now()->subDays(28))) {
            return null;
        }
        $seen = DB::table('page_views')->where('day', '>=', now()->subDays(28)->toDateString())->distinct()->pluck('path')->all();

        return collect($this->pages->urls())->map(fn ($u) => '/'.ltrim((string) parse_url($u, PHP_URL_PATH), '/'))
            ->reject(fn ($p) => in_array($p, $seen, true))->values()->all();
    }

    /** @return list<array{0: string, 1: string}> */
    private function vitals(\DateTimeInterface $since): array
    {
        $out = [];
        foreach (self::BUDGET as $metric => $budget) {
            $values = WebVital::query()->where('metric', $metric)->where('device', 'mobile')->where('day', '>=', $since)->orderBy('value')->pluck('value')->all();
            if ($values === []) {
                continue;
            }
            $p75 = $values[(int) floor(0.75 * (count($values) - 1))];
            $shown = $metric === 'CLS' ? number_format($p75, 3) : number_format($p75).' ms';
            $limit = $metric === 'CLS' ? (string) $budget : number_format($budget).' ms';
            $out[] = [$metric, $shown.' '.($p75 <= $budget ? '✓ within' : '✗ over').' the '.$limit.' budget ('.count($values).' visits)'];
        }

        return $out;
    }

    /** @return list<string> */
    private function stale(): array
    {
        $cutoff = now()->subMonths(6);
        $posts = Post::query()->published()->get()->filter(fn (Post $p) => $p->updatedDate()->lt($cutoff))
            ->map(fn (Post $p) => parse_url($p->url(), PHP_URL_PATH).' (updated '.$p->updatedDate()->format('M j, Y').')');
        $site = $this->pages->lastModified();
        $builtIn = $site->lt($cutoff) ? ['Every built-in page (settings and fleet unchanged since '.$site->format('M j, Y').')'] : [];

        return [...$posts->values()->all(), ...$builtIn];
    }
}
