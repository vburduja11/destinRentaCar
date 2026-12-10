{{--
  Car type page (/cars/{slug}), SEO part 3. Every sentence comes from the fleet or the settings (SiteFacts);
  facts that are not set yet are left out. Built on the info page shell (Figma page 3:3).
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
@endphp
<x-site::page :title="$label">
    <nav aria-label="Breadcrumb" class="text-caption text-ink-muted"><a href="{{ route('home') }}" class="hover:text-ink">Home</a> <span aria-hidden="true">/</span> <a href="{{ route('cars.index') }}" class="hover:text-ink">Cars</a> <span aria-hidden="true">/</span> <span aria-current="page">{{ $label }}</span></nav>
    <p class="mt-6 text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Destin · Miramar Beach · 30A</p>
    <h1 class="mt-3 text-[40px] font-semibold leading-[44px] tracking-[-0.03em] text-ink text-balance lg:text-[56px] lg:leading-[60px]">{{ $label }} in Destin, FL</h1>
    <p class="mt-4 text-body-l text-ink-secondary">{{ $facts->who() }} Our {{ $classes->count() > 1 ? $plural.' are the '.$names : $noun.' is the '.$names }}, or a similar model, ready for the beach, the bridge traffic and the drive along US 98.</p>

    <x-site::quick-answer>
        The {{ $names }} {{ $classes->count() > 1 ? 'rent' : 'rents' }} from {{ $from }} a day at {{ $business->name() }}.
        Pick it up free at our office at {{ $facts->address() }}{{ $airportCodes ? ", or have it delivered to {$airportCodes} ".\Illuminate\Support\Str::plural('airport', $airports->count()) : '' }}.
        To book, choose your dates at {{ preg_replace('#^https?://#', '', route('book')) }} and pay in full by card; every fee is shown before you pay.
    </x-site::quick-answer>
    <x-site::last-updated :updated="$updated" />

    <x-site::landing-section :title="'The '.$plural.' you can rent'" id="cars">
        <p>Each one is "or similar": you get this model or one of the same type and size. Prices are per day, before tax.</p>
        <ul class="mt-2 grid gap-4 sm:grid-cols-2">
            @foreach ($classes as $car)
                <li class="flex flex-col overflow-hidden rounded-3xl border border-border bg-surface shadow-sm">
                    @if ($car->photoPath())
                        <x-site::photo :path="$car->photoPath()" :alt="$car->name.' '.$noun.' rental in Destin, FL'" width="695" height="443" loading="lazy" class="aspect-[695/443] w-full bg-[#eff8f6] object-cover" />
                    @endif
                    <div class="flex flex-1 flex-col gap-2 p-5">
                        <h3 class="text-h4 font-semibold text-ink">{{ $car->displayName() }}</h3>
                        <p class="text-body-s">
                            {{ collect([$car->seats ? $car->seats.' seats' : null, $car->doors ? $car->doors.' doors' : null, $car->fuel_type ? strtolower($car->fuel_type) : null])->filter()->join(' · ') }}
                        </p>
                        @if ($car->daily_rate_cents)
                            <p><strong class="text-price-m">{{ \App\Support\Money::format($car->daily_rate_cents, true) }}</strong> a day</p>
                        @endif
                        @if ($car->description)
                            <p class="text-body-s">{{ $car->description }}</p>
                        @endif
                        <a href="{{ route('book', ['class' => $car->slug]) }}" class="mt-auto self-start pt-2">Book the {{ $car->name }}</a>
                    </div>
                </li>
            @endforeach
        </ul>
    </x-site::landing-section>

    <x-site::landing-section title="What it costs" id="costs">
        <p>You pay the whole rental when you book, so nothing is left to settle at the counter except the deposit hold.</p>
        <x-site::facts-list :items="[
            $classes->map(fn ($c) => $c->name.' from '.\App\Support\Money::format($c->daily_rate_cents, true).' a day')->join('; ').'.',
            $facts->taxes(),
            $facts->deposit(),
            $facts->payment(),
            $facts->extraDrivers(),
            $facts->extras(),
            $facts->mileage(),
            $facts->fuel(),
        ]" />
    </x-site::landing-section>

    <x-site::landing-section title="Where you pick it up" id="pickup">
        <p>{{ $facts->pickupOptions() }}</p>
        @if ($airports->isNotEmpty())
            <p>Airport pickups are self-service: you upload your license and sign online before you fly, and we email you where the car is parked and where the keys are. Read how it works at
                {!! $airports->map(fn ($l) => '<a href="'.e(route('locations.show', $landing->slugForLocation($l->code))).'">'.e(strtoupper($l->code)).'</a>')->join(', ', ' and ') !!}.</p>
        @endif
        @if ($facts->deliveryNotice())
            <p>{{ $facts->deliveryNotice() }} See <a href="{{ route('delivery') }}">delivery and pickup</a> for every place and fee.</p>
        @endif
    </x-site::landing-section>

    <x-site::landing-section title="How booking works" id="how">
        <ol class="flex flex-col gap-3">
            @foreach ($steps as $i => $step)
                <li class="flex gap-3"><span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-ink text-label-s font-semibold text-white">{{ $i + 1 }}</span><span><strong>{{ $step['title'] }}.</strong> {{ $step['text'] }}</span></li>
            @endforeach
        </ol>
    </x-site::landing-section>

    <x-site::landing-section title="Who can drive" id="drivers">
        <x-site::facts-list :items="[$facts->age(), $facts->license(), $facts->insurance()]" />
        @if ($golf)
            <h3 class="mt-3 text-h4 font-semibold text-ink">Driving a golf cart on the street</h3>
            <p>{{ $facts->answer('site.golf_cart_rules') ?? 'Street rules for golf carts depend on the road and the county. Call or text us before you drive and we will confirm where you can take it'.($business->phone() ? ' at '.$business->phone() : '').'.' }}</p>
        @endif
        @if ($van)
            <h3 class="mt-3 text-h4 font-semibold text-ink">Driving the passenger van</h3>
            <p>{{ $facts->answer('site.passenger_van_license') ?? 'Ask us which license you need for the passenger van before you book'.($business->phone() ? ': call or text '.$business->phone() : '').'.' }}</p>
        @endif
    </x-site::landing-section>

    <x-site::landing-section title="Returning it" id="return">
        <x-site::facts-list :items="[$facts->afterHours(), $facts->lateReturn(), $facts->cancellation(), $facts->rentalLength(), $facts->notAllowed()]" />
    </x-site::landing-section>

    @if ($others->isNotEmpty())
        <x-site::landing-section title="Other cars we rent" id="others">
            <ul class="flex flex-wrap gap-2">
                @foreach ($others as $other)
                    <li><a href="{{ route('cars.show', $other) }}" class="!no-underline inline-flex rounded-full border border-border-strong bg-surface px-4 py-2 text-label-m">{{ \App\Domain\Site\Seo\LandingPages::CARS[$other]['label'] }}</a></li>
                @endforeach
            </ul>
            <p>Questions? {{ $facts->contact() }}</p>
        </x-site::landing-section>
    @endif

    <div class="mt-12 flex flex-col gap-3 sm:flex-row">
        <x-site::button :href="route('book', ['type' => $kinds[0] ?? null])" size="lg">See prices for your dates</x-site::button>
    </div>
</x-site::page>
