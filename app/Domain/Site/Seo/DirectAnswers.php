<?php

namespace App\Domain\Site\Seo;

use App\Domain\Settings\Policy;
use App\Domain\Site\SiteCatalog;
use App\Models\Location;
use Illuminate\Support\Str;

/**
 * AI answer optimisation (SEO phase 2): every key page opens with a 40–60 word direct answer and a small facts
 * table (price from, deposit, age, airports; delivery fees only when the agency turns them on). Built from the
 * settings and the fleet only: a fact that is not set is left out, never guessed. The agency can replace the
 * answer per page (Agency › Page SEO › Intro).
 */
final class DirectAnswers
{
    public const MIN_WORDS = 40;

    public const MAX_WORDS = 60;

    public function __construct(
        private readonly SiteFacts $facts,
        private readonly SiteCatalog $catalog,
        private readonly LandingPages $landing,
        private readonly Policy $policy,
    ) {}

    /** The agency's intro for this page if set, else the generated answer. */
    public function text(SeoPage|string $page): ?string
    {
        if ($page instanceof SeoPage) {
            return $page->intro ?? $this->generated($page->key);
        }

        return $this->generated($page);
    }

    public function generated(string $key): ?string
    {
        $f = $this->facts;
        $name = $f->name();
        $airports = $this->airportCodes();
        $from = $f->fromPriceInStock($this->catalog->classes());
        $book = 'To book, choose your dates at '.preg_replace('#^https?://#', '', route('book')).'.';
        $office = "Pick up free at our office at {$f->address()}";
        $where = $office.($airports ? ", or we bring the car to {$airports} ".Str::plural('airport', $this->airportCount()) : '').'.';
        $age = ($a = $f->int('drivers.min_age')) ? "Drivers must be at least {$a}." : null;
        $deposit = ($d = SiteFacts::dollars($f->int('money.deposit_default_cents'))) ? "A refundable {$d} deposit hold is released after the return." : null;

        $sentences = match (true) {
            $key === 'home' => ["{$name} rents cars, SUVs, minivans, vans and golf carts in Destin and Miramar Beach, Florida".($from ? ", from {$from} a day" : '').'.', $where, $book, $age, 'Every fee is shown before you pay.'],
            $key === 'cars' => ["{$name} rents {$this->catalog->classes()->count()} kinds of vehicle in Destin and Miramar Beach".($from ? ", from {$from} a day" : '').': SUVs, minivans, sports and luxury cars, passenger and cargo vans and golf carts.', $where, $book, $age],
            str_starts_with($key, 'car-') => $this->car(Str::after($key, 'car-'), $where, $book, $age),
            $key === 'locations' => ["{$name} meets you where your trip starts on the Emerald Coast.", $where, 'We also deliver to hotels, homes and vacation rentals in Destin, Miramar Beach and along 30A.', $book],
            str_starts_with($key, 'place-') => $this->place(Str::after($key, 'place-'), $where, $book, $age),
            $key === 'delivery' => ["{$name} can meet you at our office, at the airport or at your address.", $office.'.', $airports ? "At {$airports}, one of our team gives you the keys." : null, 'We also bring cars to hotels, homes and vacation rentals in Destin, Miramar Beach and along 30A.', $book],
            $key === 'how-it-works' => ["Renting from {$name} takes four steps.", 'Book online and pay once by card.', "Upload each driver's license so our team can check it by hand.", 'Sign the rental agreement online.', 'Then pick up at our office or meet us at the airport.', $deposit],
            $key === 'faq' => ["Quick answers about renting a car from {$name} in Destin and Miramar Beach, Florida.", $age, $deposit, 'You pay in full by card when you book, and every fee is shown before you pay.', $where],
            $key === 'contact' => ["{$name} is at {$f->address()}.", $f->contact(), $f->hours(), 'Pick up and return there for free, or book online and we meet you at the airport or your address.'],
            default => [],
        };

        return $this->fit(array_values(array_filter($sentences)));
    }

    /** Pages that may show a "from" price (owner, Dec 10: place and delivery pages show no prices). */
    private const PRICE_PAGES = ['home', 'cars', 'faq'];

    /** Pages that may show the deposit (the money pages only, not the car and place pages). */
    private const DEPOSIT_PAGES = ['faq', 'how-it-works'];

    /**
     * @return list<array{0: string, 1: string}> [label, value] rows; a fact that is not set is left out. Prices
     *                                           only where the owner allows them; delivery fees only when the agency turns them on.
     */
    public function facts(string $key): array
    {
        $isCar = str_starts_with($key, 'car-');
        $classes = $isCar ? $this->landing->classesFor(Str::after($key, 'car-')) : $this->catalog->classes();
        $rows = [];
        if (($isCar || in_array($key, self::PRICE_PAGES, true)) && ($from = $this->facts->fromPriceInStock($classes))) {
            $rows[] = ['Price from', "{$from} a day"];
        }
        if (in_array($key, self::DEPOSIT_PAGES, true) && ($d = SiteFacts::dollars($this->facts->int('money.deposit_default_cents')))) {
            $rows[] = ['Deposit hold', "{$d}, refundable"];
        }
        if ($a = $this->facts->int('drivers.min_age')) {
            $rows[] = ['Minimum age', "{$a} years"];
        }
        $rows[] = ['Office pickup', 'Free · '.$this->facts->address()];
        if ($codes = $this->airportCodes()) {
            $rows[] = ['Airports', $codes];
        }
        if ($this->policy->get('seo.facts_delivery_fees') === true) {
            $fees = $this->facts->airports()->map(fn (Location $l) => ($fee = $this->facts->feeEachWay($l)) ? strtoupper((string) $l->code).' '.$fee : null)->filter()->join(' · ');
            if ($fees !== '') {
                $rows[] = ['Delivery fees', $fees.' each way'];
            }
        }

        return $rows;
    }

    public static function words(string $text): int
    {
        return count(preg_split('/\s+/', trim($text)) ?: []);
    }

    /** @return list<?string> */
    private function car(string $slug, string $where, string $book, ?string $age): array
    {
        $page = LandingPages::CARS[$slug] ?? null;
        $classes = $this->landing->classesFor($slug);
        if ($page === null || $classes->isEmpty()) {
            return [];
        }
        $from = $this->facts->fromPriceInStock($classes);
        $names = $classes->map(fn ($c) => $c->name)->join(', ', ' or ');

        return ["Rent a {$page['noun']} in Destin and Miramar Beach from {$this->facts->name()}: the {$names} or a similar model".($from ? ", from {$from} a day" : '').'.', $where, $book, $age, 'Every fee is shown before you pay.'];
    }

    /** @return list<?string> */
    private function place(string $slug, string $where, string $book, ?string $age): array
    {
        $place = LandingPages::PLACES[$slug] ?? null;
        if ($place === null) {
            return [];
        }
        $name = $this->facts->name();
        if ($location = $this->landing->location($slug)) {
            return ["{$name} delivers rental cars to {$place['name']}.", $this->facts->airportHandoff($location), 'Your paperwork is done online before you land, so there is no counter and no line.', $book, $age];
        }
        if ($slug === 'miramar-beach') {
            return ["{$name} is in Miramar Beach, at {$this->facts->address()}.", 'Pick up and return at our office for free.', 'We also bring cars to hotels, homes and vacation rentals in Miramar Beach.', $book, $age];
        }

        return ["{$name} delivers rental cars to hotels, homes and vacation rentals in {$place['name']}, Florida.", $where, $book, $age];
    }

    /**
     * Whole sentences, in order, up to 60 words; more are added until at least 40.
     *
     * @param  list<string>  $sentences
     */
    private function fit(array $sentences): ?string
    {
        $out = [];
        $count = 0;
        foreach ($sentences as $s) {
            $n = self::words($s);
            if ($count + $n > self::MAX_WORDS) {
                if ($count >= self::MIN_WORDS) {
                    break;
                }

                continue;
            }
            $out[] = $s;
            $count += $n;
        }

        return $out === [] ? null : implode(' ', $out);
    }

    private function airportCodes(): string
    {
        return $this->facts->airports()->map(fn (Location $l) => strtoupper((string) $l->code))->join(', ', ' and ');
    }

    private function airportCount(): int
    {
        return $this->facts->airports()->count();
    }
}
