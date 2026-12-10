{{--
  Place page (/locations/{slug}), Figma "Location pages v3" (573:2538): a photo hero, three arrival steps,
  a short reasons band, the quick answer, the map, cars with photos, a few questions and the other places.
  Kept simple on purpose (owner, Dec 10): no prices, no payment steps, and never the parking spot or key place,
  which only the renter gets by email. Facts not set yet are left out.
--}}
@php
    /** @var \App\Domain\Site\Seo\SiteFacts $facts */
    $business = app(\App\Domain\Settings\BusinessIdentity::class);
    $name = $place['name'];
    $isOffice = $slug === 'miramar-beach';
    $code = $location?->code;
    $short = $code ? strtoupper($code) : $name;
    $kind = $location ? 'airport' : ($isOffice ? 'office' : 'area');
    $bookUrl = preg_replace('#^https?://#', '', route('book'));
    $mapTarget = $code ?? match ($slug) { 'destin' => 'destin', '30a' => 'seaside', default => 'office' };
    $mapsUrl = $isOffice ? $business->directionsUrl() : 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($location ? preg_replace('/\s*\(.*\)$/', '', $name) : $name.', FL');
    $notes = ['office' => ['Our office, Miramar Beach', 'Pickup and return here are free.']];
    if ($code) {
        $notes[$code] = [$short.' airport', 'One of our team gives you the keys.'];
    } elseif (! $isOffice) {
        $notes[$mapTarget] = [$name, 'Delivered to your door.'];
    }

    // Each place gets its own headline; the rest of the page is the same template.
    $heroes = [
        'vps' => ['Land at VPS. Your car is ', 'already there', '.'],
        'ecp' => ['Fly into ECP and drive ', 'straight to the coast', '.'],
        'dts' => ['Flying into DTS? ', 'Your car is ready', '.'],
        'office' => ['Pick up at our ', 'Miramar Beach', ' office.'],
        'seaside' => ['Your car, ', 'delivered', ' to your 30A rental.'],
        'destin' => ['Beach days in Destin start ', 'at your door', '.'],
    ];
    [$h1a, $h1b, $h1c] = $heroes[$mapTarget] ?? ['Car rental in ', $name, '.'];
    $pill = ['airport' => $short.' · '.preg_replace('/\s*\(.*\)$/', '', $name), 'office' => 'Miramar Beach · Our office', 'area' => $name.' · Delivered to your door'][$kind];
    $lead = [
        'airport' => 'Skip the rental counter. Do the paperwork online before you fly; when you land, one of our team gives you the keys.',
        'office' => 'Meet our team at '.$facts->address().', get the keys in person and head for the beach.',
        'area' => 'We bring the car to your hotel, home or vacation rental in '.$name.', so your trip starts at the door, not at a rental counter.',
    ][$kind];
    $cta = ['airport' => 'Book a '.$short.' pickup', 'office' => 'Book an office pickup', 'area' => 'Book a '.$name.' delivery'][$kind];
    $trust = ['airport' => ['No counter, no line', 'Paperwork done online', 'Local team on call'], 'office' => ['Meet us in person', 'Paperwork done online', 'Free pickup and return'], 'area' => ['Delivered to your door', 'Paperwork done online', 'Local team on call']][$kind];

    $steps = [
        'airport' => [['airport', 'Land at '.$short, 'Grab your bags. There is no rental counter to queue at.'], ['user', 'Get your keys', 'One of our team meets you at the airport and gives you the keys.'], ['sun', 'Drive to the beach', 'Destin, Miramar Beach and 30A are a short drive away.']],
        'office' => [['calendar', 'Book online', 'Pick your dates and a car. The paperwork is done online before you arrive.'], ['home', 'Meet us at the office', 'Our team hands you the keys at '.$facts->address().'.'], ['sun', 'Head for the beach', 'Bring the car back to the office when your trip ends.']],
        'area' => [['calendar', 'Book online', 'Choose a car and enter your address in '.$name.'. The paperwork is done online.'], ['delivery', 'We bring the car', 'We deliver it to your hotel, home or vacation rental.'], ['sun', 'Enjoy the coast', 'When your trip ends we collect it, or you return it at our office.']],
    ][$kind];
    $reasons = [
        ['shield', $kind === 'area' ? 'Delivered to your door' : ($kind === 'office' ? 'Meet us in person' : 'No counter, no line'), $kind === 'area' ? 'No trip to a rental desk.' : 'Your car is ready when you are.'],
        ['license', 'Paperwork online', 'License check and signing before your trip.'],
        ['clock', 'Easy returns', $kind === 'airport' ? 'We email you how to drop the car off.' : 'Return here or at our office.'],
        ['phone', 'Local team', 'Real people in Miramar Beach, a call away.'],
    ];

    $faq = fn (string $q, ?string $a) => $a && ! preg_match('/\$\d/', $a) ? (object) ['question' => $q, 'answer' => $a, 'pending' => false] : null;
    $needs = 'A valid driver\'s license and your insurance card. You upload them online and our team checks them by hand before your trip.';
    $questions = array_values(array_filter(match ($kind) {
        'airport' => [
            $faq("How do I get my car at {$short}?", 'When you land, one of our team gives you the keys. The paperwork is already done online.'),
            $faq('Is there a rental counter?', 'No. You upload your license and sign the rental agreement online before you fly, so there is nothing to fill in when you land.'),
            $faq('How do I return the car?', trim('Before your return we email you the drop-off instructions. Tap "Car dropped off" in Manage My Booking and our team checks the car. '.$facts->airportAfterHours())),
            $faq('What do I need to rent?', $needs),
        ],
        'office' => [
            $faq('Where is your office?', trim('At '.$facts->address().'. '.$facts->hours())),
            $faq('Can I return the car somewhere else?', 'Yes. Pickup and return places can differ: for example, pick up here and have us collect the car from your rental.'),
            $faq('Can I return the car after hours?', $facts->afterHours()),
            $faq('What do I need to rent?', $needs),
        ],
        default => [
            $faq("Where do you deliver in {$name}?", 'To hotels, homes and vacation rentals in '.$zips->pluck('towns')->join(' and ').'.'),
            $faq('How early should I book delivery?', $facts->deliveryNotice()),
            $faq('Can I return the car somewhere else?', 'Yes. Pickup and return places can differ: for example, have the car delivered to '.$name.' and return it at our office.'),
            $faq('What do I need to rent?', $needs),
        ],
    }));

    $cars = $classesAll->filter(fn ($c) => $c->photoPath())->take(4);
    $h2 = 'text-[28px] font-semibold leading-[34px] tracking-[-0.03em] text-ink lg:text-[36px] lg:leading-[42px]';
    $eyebrow = 'text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep';
@endphp
<x-site::page :title="$name" wide>
    <div class="mx-auto max-w-[1440px] px-4 pt-2 lg:px-10 lg:pt-6">
        <nav aria-label="Breadcrumb" class="mb-3 px-1 text-caption text-ink-muted lg:px-10"><a href="{{ route('home') }}" class="hover:text-ink">Home</a> <span aria-hidden="true">/</span> <a href="{{ route('locations.index') }}" class="hover:text-ink">Locations</a> <span aria-hidden="true">/</span> <span aria-current="page">{{ $name }}</span></nav>

        {{-- 01 Header: simple text on the page background (owner, Dec 10: no photo banner here). --}}
        <section data-place-hero class="flex max-w-[880px] flex-col px-1 pt-4 lg:px-10 lg:pt-10" aria-labelledby="place-title">
            <p class="inline-flex w-fit items-center gap-2 rounded-full bg-brand-soft px-3.5 py-2 text-label-s font-medium text-gulf-deep lg:text-label-m">
                <x-dynamic-component :component="'site-'.($kind === 'airport' ? 'airport' : ($kind === 'office' ? 'home' : 'delivery'))" class="size-4" aria-hidden="true" />{{ $pill }}
            </p>
            <h1 id="place-title" class="mt-4 text-[36px] font-semibold leading-[40px] tracking-[-0.03em] text-ink text-balance lg:mt-5 lg:text-[56px] lg:leading-[60px]">{{ $h1a }}<span class="text-gulf-deep">{{ $h1b }}</span>{{ $h1c }}</h1>
            <p class="mt-4 max-w-[640px] text-body-m text-ink-secondary lg:text-body-l">{{ $lead }}</p>
            <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                <x-site::button :href="route('book', $code ? ['pickup_place' => $code, 'return_place' => $code] : [])" size="lg">{{ $cta }}</x-site::button>
                @if ($business->phone())
                    <a href="tel:{{ $business->phoneE164() }}" class="drc-press inline-flex h-[52px] items-center justify-center gap-2 rounded-full border-[1.5px] border-border-strong bg-surface px-6 text-button-m font-semibold text-ink hover:bg-subtle"><x-site-phone class="size-5 text-gulf-deep" aria-hidden="true" />Call or text {{ $business->phone() }}</a>
                @endif
            </div>
            <ul class="mt-5 flex flex-wrap gap-x-5 gap-y-2">
                @foreach ($trust as $t)
                    <li class="flex items-center gap-1.5 text-label-s font-medium text-ink-secondary"><x-site-check class="size-4 text-gulf-deep" aria-hidden="true" />{{ $t }}</li>
                @endforeach
            </ul>
        </section>
    </div>

    <div class="mx-auto flex max-w-[1440px] flex-col gap-16 px-5 pb-20 pt-16 lg:gap-24 lg:px-20 lg:pt-24">
        {{-- 02 Three steps, no payment talk. --}}
        <section aria-labelledby="steps-title" class="flex flex-col gap-8" x-reveal>
            <div class="flex flex-col gap-3">
                <p class="{{ $eyebrow }}">{{ $kind === 'airport' ? 'Your arrival' : 'How it works' }}</p>
                <h2 id="steps-title" class="{{ $h2 }}">{{ $kind === 'airport' ? 'From the gate to the beach, in three steps' : 'Three easy steps' }}</h2>
            </div>
            <ol class="grid gap-4 lg:grid-cols-3 lg:gap-5">
                @foreach ($steps as $i => [$icon, $title, $text])
                    <li data-step class="flex gap-4 rounded-[24px] border border-border bg-surface p-5 lg:flex-col lg:gap-3.5 lg:rounded-[28px] lg:p-8" style="--i: {{ $i }}">
                        <div class="flex shrink-0 items-center justify-between">
                            <span class="flex size-12 items-center justify-center rounded-[16px] bg-brand-soft text-gulf-deep lg:size-14 lg:rounded-[18px]"><x-dynamic-component :component="'site-'.$icon" class="size-6" aria-hidden="true" /></span>
                            <span class="hidden text-[48px] font-semibold leading-none tracking-[-0.03em] text-border lg:block" aria-hidden="true">0{{ $i + 1 }}</span>
                        </div>
                        <div class="flex flex-col gap-1 lg:gap-3.5">
                            <h3 class="text-label-m font-semibold text-ink lg:text-h4">{{ $title }}</h3>
                            <p class="text-body-s text-ink-secondary lg:text-body-m">{{ $text }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
            <ul class="grid grid-cols-2 gap-x-4 gap-y-5 rounded-[24px] bg-deepest p-5 lg:rounded-[28px] lg:grid-cols-4 lg:gap-0 lg:px-4 lg:py-8">
                @foreach ($reasons as $i => [$icon, $title, $text])
                    <li @class(['flex gap-3.5 lg:px-6', 'lg:border-l lg:border-white/10' => $i > 0])>
                        <x-dynamic-component :component="'site-'.$icon" class="size-6 shrink-0 text-gulf" aria-hidden="true" />
                        <div><p class="text-label-m font-medium text-white">{{ $title }}</p><p class="mt-1 text-body-s text-white/70">{{ $text }}</p></div>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- 03 Quick answer (what Google and AI assistants quote) beside a small map, zoomed in on this place. --}}
        @php
            // viewBox per place (map units 1200 × 640) and, on phones, where to start the sideways scroll (0..1).
            [$view, $scroll] = match ($mapTarget) {
                'ecp' => ['250 80 940 501', 0.8],
                'seaside' => ['250 120 570 304', 0.6],
                'vps' => ['90 50 560 300', 0.3],
                default => ['120 120 480 256', 0.45], // DTS, Destin, our office: all close together
            };
        @endphp
        <section aria-labelledby="map-title" class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] lg:items-center lg:gap-14">
            <div class="flex flex-col gap-4">
                <p class="{{ $eyebrow }}">On the map</p>
                <h2 id="map-title" class="{{ $h2 }}">{{ $isOffice ? 'Where our office is' : 'Where '.$short.' is, and where we are' }}</h2>
                @if ($location?->drive_miles && $location?->drive_minutes)
                    <p class="text-body-m text-ink-secondary">{{ $name }} is {{ $location->drive_miles }} miles, about a {{ $location->drive_minutes }}-minute drive from our office.</p>
                @endif
                <div class="[&_[data-quick-answer]]:mt-2">
                    <x-site::quick-answer>
                        @if ($kind === 'airport')
                            {{ $business->name() }} delivers rental cars to {{ $name }}. {{ $facts->airportHandoff($location) }} To book, choose {{ $short }} as your pickup place at {{ $bookUrl }}.
                        @elseif ($kind === 'office')
                            Pick up and return your rental car at our office at {{ $facts->address() }}; it is free. To book, choose your dates and "Our office" at {{ $bookUrl }}.
                        @else
                            {{ $business->name() }} will deliver your rental car to your hotel, home or vacation rental in {{ $name }}, or you pick it up at our office at {{ $facts->address() }}. To book, choose "A spot you choose" and enter your address at {{ $bookUrl }}.
                        @endif
                    </x-site::quick-answer>
                    <x-site::last-updated :updated="$updated" />
                </div>
                <p class="text-body-s text-ink-secondary"><a href="{{ $mapsUrl }}" target="_blank" rel="noopener" class="font-medium text-ink underline underline-offset-4">Open {{ $isOffice ? 'directions to our office' : $name }} in Google Maps</a> (opens in a new tab).</p>
            </div>
            <div data-coast-map x-reveal x-data="coastDrive(@js($notes))" x-init="setTimeout(() => go('{{ $mapTarget }}'), 900)" class="relative overflow-hidden rounded-[24px] bg-gulf-800 shadow-md lg:rounded-[28px]">
                <div class="drc-coast overflow-x-auto overflow-y-hidden overscroll-x-contain sm:overflow-visible" tabindex="0" aria-label="Coast map, scrolls sideways"
                    x-init="if ($el.scrollWidth > $el.clientWidth) $el.scrollLeft = $el.scrollWidth * {{ $scroll }} - $el.clientWidth / 2">
                    <x-site::coast-map :codes="array_values(array_filter(['office', $code]))" :view="$view" class="block h-auto w-[560px] max-w-none sm:w-full" />
                </div>
                <div x-show="target && !driving" x-cloak x-transition.opacity class="pointer-events-none absolute bottom-3 left-3 max-w-[calc(100%-24px)] rounded-2xl bg-surface/95 px-3.5 py-2 shadow-md">
                    <p class="text-label-s font-medium text-ink" x-text="note[0] ?? ''"></p>
                    <p class="text-caption text-ink-secondary" x-text="note[1] ?? ''"></p>
                </div>
                <p class="sr-only" aria-live="polite" x-text="announce"></p>
            </div>
        </section>

        {{-- 04 Cars with photos, no prices. --}}
        @if ($cars->isNotEmpty())
            <section aria-labelledby="cars-title" class="flex flex-col gap-8" x-reveal>
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div class="flex flex-col gap-3">
                        <p class="{{ $eyebrow }}">{{ $kind === 'area' ? 'Delivered in '.$name : 'Every car, at '.$short }}</p>
                        <h2 id="cars-title" class="{{ $h2 }}">Cars you can get here</h2>
                    </div>
                    <a href="{{ route('cars.index') }}" class="inline-flex items-center gap-1.5 text-label-m font-medium text-ink hover:underline">See all cars<x-site-arrow-right class="size-4" aria-hidden="true" /></a>
                </div>
                <ul class="-mx-5 flex snap-x snap-mandatory gap-3 overflow-x-auto px-5 pb-2 lg:mx-0 lg:grid lg:grid-cols-4 lg:gap-4 lg:overflow-visible lg:px-0 lg:pb-0" aria-label="Cars, swipe for more">
                    @foreach ($cars as $car)
                        @php $carPage = $landing->carSlugForClass($car); @endphp
                        <li class="group relative w-[260px] shrink-0 snap-start overflow-hidden rounded-[24px] border border-border bg-surface lg:w-auto">
                            <div class="aspect-[16/11] overflow-hidden bg-brand-soft"><x-site::photo :path="$car->photoPath()" width="695" height="443" :alt="$car->photoAlt()" loading="lazy" class="size-full object-cover transition-transform duration-smooth ease-standard group-hover:scale-[1.03]" /></div>
                            <div class="flex flex-col gap-1 p-5">
                                <h3 class="text-label-m font-semibold text-ink"><a href="{{ $carPage ? route('cars.show', $carPage) : route('book') }}" class="after:absolute after:inset-0">{{ $car->displayName() }}</a></h3>
                                @if ($car->seats)<p class="text-body-s text-ink-secondary">{{ $car->seats }} seats</p>@endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- 05 A few questions. --}}
        @if ($questions)
            <section aria-labelledby="faq-title" class="grid gap-8 lg:grid-cols-[minmax(0,380px)_1fr] lg:gap-16" x-reveal>
                <div class="flex flex-col gap-3">
                    <p class="{{ $eyebrow }}">Questions</p>
                    <h2 id="faq-title" class="{{ $h2 }}">{{ $kind === 'airport' ? $short.' pickup questions' : ($kind === 'office' ? 'Office pickup questions' : $name.' delivery questions') }}</h2>
                    <a href="{{ route('faq') }}" class="mt-2 inline-flex items-center gap-1.5 text-label-m font-medium text-gulf-deep hover:underline">All questions<x-site-arrow-right class="size-4" aria-hidden="true" /></a>
                </div>
                <x-site::faq-list :faqs="$questions" prefix="place" />
            </section>
        @endif

        {{-- 06 Other places as photo cards. --}}
        <section aria-labelledby="others-title" class="flex flex-col gap-8" x-reveal>
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div class="flex flex-col gap-3">
                    <p class="{{ $eyebrow }}">More places</p>
                    <h2 id="others-title" class="{{ $h2 }}">More places we meet you</h2>
                </div>
                <a href="{{ route('delivery') }}" class="inline-flex items-center gap-1.5 text-label-m font-medium text-ink hover:underline">Delivery & pickup<x-site-arrow-right class="size-4" aria-hidden="true" /></a>
            </div>
            @include('site.landing.partials.place-cards', ['slugs' => array_values(array_diff($landing->placeSlugs(), [$slug]))])
        </section>
    </div>

    @include('site.info.cta')
</x-site::page>
