<?php

namespace App\Http\Controllers;

use App\Domain\Site\Faq;
use App\Domain\Site\FaqCatalog;
use App\Domain\Site\HowItWorks;
use App\Domain\Site\Seo\LandingPages;
use App\Domain\Site\Seo\Posts;
use App\Domain\Site\Seo\PublicPages;
use App\Domain\Site\Seo\SiteFacts;
use App\Domain\Site\SiteCatalog;
use App\Models\Location;
use App\Models\Post;
use App\Models\VehicleClass;
use Illuminate\Http\Response;

/**
 * /llms.txt and /llms-full.txt (llmstxt.org) for AI assistants, built from the settings on every request so
 * they never go stale. Plain, quotable sentences; anything not set yet is left out.
 */
class LlmsController
{
    public function __construct(
        private readonly SiteFacts $facts,
        private readonly SiteCatalog $catalog,
        private readonly LandingPages $landing,
        private readonly PublicPages $pages,
        private readonly Posts $posts,
    ) {}

    public function summary(): Response
    {
        return $this->text($this->build(full: false));
    }

    public function full(FaqCatalog $faqs, HowItWorks $how): Response
    {
        $out = $this->build(full: true);

        $out[] = '## How renting works';
        foreach ($how->steps() as $i => $step) {
            $out[] = ($i + 1).". {$step['title']}: {$step['text']}";
        }
        $out[] = '';

        foreach ($this->landing->placeSlugs() as $slug) {
            $location = $this->landing->location($slug);
            if ($location === null) {
                continue;
            }
            $out[] = '## '.LandingPages::PLACES[$slug]['name'];
            foreach (array_filter([
                ($fee = $this->facts->feeEachWay($location)) ? "{$this->facts->name()} delivers rental cars to ".LandingPages::PLACES[$slug]['name']." for {$fee} each way." : null,
                $this->facts->airportHandoff($location),
                $this->facts->airportDropoff($location),
                $this->facts->airportAfterHours(),
                $this->facts->airportDeposit(),
            ]) as $line) {
                $out[] = "- {$line}";
            }
            $out[] = '- Page: '.route('locations.show', $slug);
            $out[] = '';
        }

        foreach ($this->posts->published() as $post) {
            $out[] = '## '.$post->title;
            $out[] = '- Page: '.$post->url();
            if ($post->answer) {
                $out[] = $post->answer;
            }
            foreach ($post->faqs ?? [] as $faq) {
                if (filled($faq['question'] ?? null) && filled($faq['answer'] ?? null)) {
                    $out[] = "- {$faq['question']} {$faq['answer']}";
                }
            }
            $out[] = '';
        }

        $out[] = '## Frequently asked questions';
        foreach (collect($faqs->grouped())->flatten(1)->reject(fn (Faq $f) => $f->pending)->unique('question') as $faq) {
            $out[] = "### {$faq->question}";
            $out[] = $faq->answer;
            $out[] = '';
        }

        return $this->text($out);
    }

    /** @return list<string> */
    private function build(bool $full): array
    {
        $classes = $this->catalog->classes();
        $out = [
            "# {$this->facts->name()}",
            '',
            "> {$this->facts->who()} Book online at ".route('book').', pay in full by card, and pick up free at our office or have the car delivered.',
            '',
            '## Contact',
            "- Address: {$this->facts->address()}",
            ...array_map(fn ($l) => "- {$l}", array_values(array_filter([$this->facts->contact(), $this->facts->hours()]))),
            '- Website: '.url('/'),
            '',
            '## Cars and daily prices',
            ...$classes->map(fn (VehicleClass $c) => "- {$c->name} or similar: from ".SiteFacts::dollars($c->daily_rate_cents).' a day ('.$c->category->singular().($c->seats ? ", {$c->seats} seats" : '').')')->all(),
            '',
            '## Pickup places',
            "- {$this->facts->pickupOptions()}",
            ...$this->facts->airports()->map(fn (Location $l) => '- '.$l->siteSubtitle().' ('.strtoupper((string) $l->code).'): self-service airport pickup'.(($f = $this->facts->feeEachWay($l)) ? ", {$f} each way" : '').'.')->all(),
            '',
            '## Booking, deposit and cancellation',
            ...array_map(fn ($l) => "- {$l}", array_values(array_filter([
                $this->facts->payment(), $this->facts->deposit(), $this->facts->airportDeposit(), $this->facts->taxes(), $this->facts->age(),
                $this->facts->license(), $this->facts->extraDrivers(), $this->facts->mileage(), $this->facts->fuel(), $this->facts->cancellation(),
                $this->facts->afterHours(), $this->facts->lateReturn(), $this->facts->rentalLength(), $this->facts->deliveryNotice(), $this->facts->extras(),
            ]))),
            '',
            '## Car pages',
            ...array_map(fn (string $s) => '- ['.LandingPages::CARS[$s]['label'].']('.route('cars.show', $s).'): '.$this->landing->classesFor($s)->pluck('name')->join(', ', ' or ').', from '.$this->facts->fromPrice($this->landing->classesFor($s)).' a day', $this->landing->carSlugs()),
            '',
            '## Place pages',
            ...array_map(fn (string $s) => '- ['.LandingPages::PLACES[$s]['name'].']('.route('locations.show', $s).')', $this->landing->placeSlugs()),
            '',
            '## Key pages',
            '- [Book a car]('.route('book').')',
            '- [Delivery and pickup]('.route('delivery').')',
            '- [How it works]('.route('how-it-works').')',
            '- [FAQ]('.route('faq').')',
            '- [Contact]('.route('contact').'): address, phone, office hours and a map',
            ...($this->posts->published(Post::GUIDE)->isNotEmpty() ? ['- [Guides]('.route('guides.index').')'] : []),
            '- [Manage My Booking]('.route('booking.manage').'): change, pay, add a driver or cancel',
            '- [Rental terms]('.route('legal', 'terms').')',
            $full ? '- [Short version]('.url('/llms.txt').')' : '- [Full version with every answer]('.url('/llms-full.txt').')',
            '',
            ...$this->postLinks(),
            ...(($extra = $this->facts->text('seo.llms_extra')) ? ['## More from '.$this->facts->name(), $extra, ''] : []),
            'Last updated: '.$this->pages->lastModified()->toDateString(),
            '',
        ];

        return $out;
    }

    /** @param  list<string>  $lines */
    private function text(array $lines): Response
    {
        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** @return list<string> "## Guides and pages" with a link per published guide or page; nothing when none. */
    private function postLinks(): array
    {
        $links = $this->posts->published()->map(fn (Post $p) => '- ['.$p->title.']('.$p->url().')')->values()->all();

        return $links === [] ? [] : ['## Guides and pages', ...$links, ''];
    }
}
