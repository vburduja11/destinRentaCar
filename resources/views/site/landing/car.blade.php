{{--
  Car type page (/cars/{slug}). Kept simple on purpose (owner, Dec 10): a plain header with one "from" price
  worked out from the cars in stock, the cars with photos, the places we meet you, a few questions and the
  other types. No fee lists and no payment steps: every fee is shown line by line when booking.
--}}
@php
    /** @var \App\Domain\Site\Seo\SiteFacts $facts */
    $business = app(\App\Domain\Settings\BusinessIdentity::class);
    $label = $page['label'];
    $noun = $page['noun'];
    $plural = ctype_upper($noun) ? $noun.'s' : \Illuminate\Support\Str::plural($noun); // SUV → SUVs
    $names = $classes->map(fn ($c) => $c->name)->join(', ', ' or ');
    $airportCodes = $airports->map(fn ($l) => strtoupper($l->code))->join(', ', ' and ');
    $golf = in_array('golf_car', $kinds, true);
    $van = in_array('passenger_van', $kinds, true);
    $bookUrl = preg_replace('#^https?://#', '', route('book'));
    $h2 = 'text-[28px] font-semibold leading-[34px] tracking-[-0.03em] text-ink lg:text-[36px] lg:leading-[42px]';
    $eyebrow = 'text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep';

    $faq = fn (string $q, ?string $a) => $a && ! preg_match('/\$\d/', $a) ? (object) ['question' => $q, 'answer' => $a, 'pending' => false] : null;
    $questions = array_values(array_filter([
        $faq('Do I get the exact model?', 'You book a type, not a model: you get the '.$names.' or one of the same type and size.'),
        $faq('What do I need to rent?', 'A valid driver\'s license and your insurance card. You upload them online and our team checks them by hand before your trip.'),
        $airportCodes ? $faq('Can I pick it up at the airport?', 'Yes. We bring it to '.$airportCodes.' '.\Illuminate\Support\Str::plural('airport', $airports->count()).', and when you land one of our team gives you the keys.') : null,
        $golf ? $faq('Where can I drive a golf cart?', $facts->answer('site.golf_cart_rules') ?? 'Street rules for golf carts depend on the road and the county. Call or text us before you drive and we will confirm where you can take it.') : null,
        $van ? $faq('Which license do I need for the passenger van?', $facts->answer('site.passenger_van_license') ?? 'Ask us before you book: call or text '.($business->phone() ?? 'us').'.') : null,
        $faq('Can I return it after hours?', $facts->afterHours()),
    ]));

    $places = collect([['home', 'Our office', 'Miramar Beach · free', route('locations.show', 'miramar-beach')]])
        ->concat($airports->map(fn ($l) => ['airport', strtoupper($l->code).' airport', 'We meet you there', route('locations.show', $landing->slugForLocation($l->code))]))
        ->push(['delivery', 'Your door', 'Hotels and rentals', route('delivery')]);
@endphp
<x-site::page :title="$label" wide>
    <div class="mx-auto max-w-[1440px] px-4 pt-2 lg:px-10 lg:pt-6">
        <nav aria-label="Breadcrumb" class="mb-3 px-1 text-caption text-ink-muted lg:px-10"><a href="{{ route('home') }}" class="hover:text-ink">Home</a> <span aria-hidden="true">/</span> <a href="{{ route('cars.index') }}" class="hover:text-ink">Cars</a> <span aria-hidden="true">/</span> <span aria-current="page">{{ $label }}</span></nav>

        {{-- 01 Header: plain text, one "from" price. --}}
        <section class="flex max-w-[880px] flex-col px-1 pt-4 lg:px-10 lg:pt-10" aria-labelledby="car-title">
            <p class="inline-flex w-fit items-center gap-2 rounded-full bg-brand-soft px-3.5 py-2 text-label-s font-medium text-gulf-deep lg:text-label-m"><x-site-car class="size-4" aria-hidden="true" />Destin · Miramar Beach · 30A</p>
            <h1 id="car-title" class="mt-4 text-[36px] font-semibold leading-[40px] tracking-[-0.03em] text-ink text-balance lg:mt-5 lg:text-[56px] lg:leading-[60px]">{{ $label }} in <span class="text-gulf-deep">Destin, FL</span></h1>
            <p class="mt-4 max-w-[640px] text-body-m text-ink-secondary lg:text-body-l">Our {{ $classes->count() > 1 ? $plural.' are the '.$names : $noun.' is the '.$names }}, or a similar model. Pick it up at our Miramar Beach office{{ $airportCodes ? ', or we bring it to '.$airportCodes : '' }}.</p>
            @if ($from)
                <p data-from-price class="mt-5 flex items-baseline gap-1.5 text-ink"><span class="text-body-m text-ink-secondary">From</span><span class="text-[32px] font-semibold leading-none tracking-[-0.02em]">{{ $from }}</span><span class="text-body-m text-ink-secondary">a day</span></p>
            @endif
            <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                <x-site::button :href="route('book', ['type' => $kinds[0] ?? null])" size="lg">Check availability</x-site::button>
                @if ($business->phone())
                    <a href="tel:{{ $business->phoneE164() }}" class="drc-press inline-flex h-[52px] items-center justify-center gap-2 rounded-full border-[1.5px] border-border-strong bg-surface px-6 text-button-m font-semibold text-ink hover:bg-subtle"><x-site-phone class="size-5 text-gulf-deep" aria-hidden="true" />Call or text {{ $business->phone() }}</a>
                @endif
            </div>
        </section>
    </div>

    <div class="mx-auto flex max-w-[1440px] flex-col gap-16 px-5 pb-20 pt-14 lg:gap-24 lg:px-20 lg:pt-20">
        {{-- 02 The cars, with photos and no per-car prices. --}}
        <section aria-labelledby="cars-title" class="flex flex-col gap-8" x-reveal>
            <div class="flex flex-col gap-3">
                <p class="{{ $eyebrow }}">Or similar</p>
                <h2 id="cars-title" class="{{ $h2 }}">The {{ $plural }} you can rent</h2>
            </div>
            <ul @class(['grid gap-4 lg:gap-5', 'sm:grid-cols-2' => $classes->count() > 1, 'max-w-[720px]' => $classes->count() === 1])>
                @foreach ($classes as $car)
                    <li class="group relative flex flex-col overflow-hidden rounded-[28px] border border-border bg-surface">
                        @if ($car->photoPath())
                            <div class="aspect-[695/443] overflow-hidden bg-brand-soft"><x-site::photo :path="$car->photoPath()" :alt="$car->name.' '.$noun.' rental in Destin, FL'" width="695" height="443" loading="lazy" class="size-full object-cover transition-transform duration-smooth ease-standard group-hover:scale-[1.03]" /></div>
                        @endif
                        <div class="flex flex-1 items-end justify-between gap-4 p-5 lg:p-6">
                            <div class="flex flex-col gap-1">
                                <h3 class="text-h4 font-semibold text-ink">{{ $car->displayName() }}</h3>
                                <p class="text-body-s text-ink-secondary">{{ collect([$car->seats ? $car->seats.' seats' : null, $car->doors ? $car->doors.' doors' : null, $car->fuel_type ? strtolower($car->fuel_type) : null])->filter()->join(' · ') }}</p>
                            </div>
                            <a href="{{ route('book', ['class' => $car->slug]) }}" class="inline-flex shrink-0 items-center gap-1.5 text-label-m font-semibold text-gulf-deep after:absolute after:inset-0" aria-label="Book the {{ $car->name }}">Book<x-site-arrow-right class="size-4" aria-hidden="true" /></a>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- 03 Quick answer (what Google and AI assistants quote) and where we meet you. --}}
        <section aria-labelledby="places-title" class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:gap-14" x-reveal>
            <div class="flex flex-col gap-3">
                <p class="{{ $eyebrow }}">Pickup and return</p>
                <h2 id="places-title" class="{{ $h2 }}">Where you pick it up</h2>
                <div class="[&_[data-quick-answer]]:mt-2">
                    <x-site::quick-answer>
                        The {{ $names }} {{ $classes->count() > 1 ? 'rent' : 'rents' }}{{ $from ? ' from '.$from.' a day' : '' }} at {{ $business->name() }}.
                        Pick it up at our office at {{ $facts->address() }}{{ $airportCodes ? ", or have it delivered to {$airportCodes} ".\Illuminate\Support\Str::plural('airport', $airports->count()) : '' }}.
                        To book, choose your dates at {{ $bookUrl }}.
                    </x-site::quick-answer>
                    <x-site::last-updated :updated="$updated" />
                </div>
            </div>
            <ul class="grid grid-cols-2 content-start gap-3">
                @foreach ($places as [$icon, $title, $sub, $href])
                    <li class="relative flex items-center gap-3 rounded-[20px] border border-border bg-surface p-4 transition-colors duration-quick ease-standard hover:border-gulf">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-gulf-deep"><x-dynamic-component :component="'site-'.$icon" class="size-5" aria-hidden="true" /></span>
                        <span class="flex min-w-0 flex-col"><a href="{{ $href }}" class="text-label-m font-semibold text-ink after:absolute after:inset-0">{{ $title }}</a><span class="text-caption text-ink-secondary">{{ $sub }}</span></span>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- 04 A few questions. --}}
        @if ($questions)
            <section aria-labelledby="faq-title" class="grid gap-8 lg:grid-cols-[minmax(0,380px)_1fr] lg:gap-16" x-reveal>
                <div class="flex flex-col gap-3">
                    <p class="{{ $eyebrow }}">Questions</p>
                    <h2 id="faq-title" class="{{ $h2 }}">{{ $label }} questions</h2>
                    <a href="{{ route('faq') }}" class="mt-2 inline-flex items-center gap-1.5 text-label-m font-medium text-gulf-deep hover:underline">All questions<x-site-arrow-right class="size-4" aria-hidden="true" /></a>
                </div>
                <x-site::faq-list :faqs="$questions" prefix="car" />
            </section>
        @endif

        {{-- 05 Other types. --}}
        @if ($others->isNotEmpty())
            <section aria-labelledby="others-title" class="flex flex-col gap-6" x-reveal>
                <h2 id="others-title" class="text-h3 font-semibold text-ink">Other cars we rent</h2>
                <ul class="flex flex-wrap gap-2.5">
                    @foreach ($others as $other)
                        <li><a href="{{ route('cars.show', $other) }}" class="drc-press inline-flex items-center gap-2 rounded-full border border-border bg-surface px-4 py-2.5 text-label-m font-medium text-ink transition-colors duration-quick ease-standard hover:border-gulf"><x-site-car class="size-4 text-gulf-deep" aria-hidden="true" />{{ str_replace(' Rental', '', \App\Domain\Site\Seo\LandingPages::CARS[$other]['label']) }}<x-site-arrow-right class="size-4" aria-hidden="true" /></a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    @include('site.info.cta')
</x-site::page>
