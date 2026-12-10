{{--
  Place page (/locations/{slug}), SEO part 3: an airport (self-service handoff from the settings) or an area
  (address delivery priced by the delivery rings, or our office in Miramar Beach). Facts not set yet are left out.
--}}
@php
    /** @var \App\Domain\Site\Seo\SiteFacts $facts */
    $business = app(\App\Domain\Settings\BusinessIdentity::class);
    $name = $place['name'];
    $isOffice = $slug === 'miramar-beach';
    $code = $location?->code;
    $fee = $location ? $facts->feeEachWay($location) : null;
    $handoff = $location ? $facts->airportHandoff($location) : null;
    $cheapest = $facts->fromPrice($classesAll);
    $mapTarget = $code ?? match ($slug) { 'destin' => 'destin', '30a' => 'seaside', default => 'office' };
    $mapsUrl = $isOffice ? $business->directionsUrl() : 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($location ? preg_replace('/\s*\(.*\)$/', '', $name) : $name.', FL');
    $areaFees = $zips->filter(fn ($z) => $z['fee'] !== null);
    $notes = ['office' => ['Our office, Miramar Beach', 'Pickup and return here are free.']];
    if ($code) {
        $notes[$code] = [$name, $fee ? "Delivery and collection: {$fee} each way." : 'Fee shown at booking.'];
    } elseif (! $isOffice) {
        $notes[$mapTarget] = [$name, $areaFees->isNotEmpty() ? 'Delivery: '.$areaFees->pluck('fee.fee')->unique()->join(' or ').' each way.' : 'Fee shown at booking.'];
    }
@endphp
<x-site::page :title="$name">
    <nav aria-label="Breadcrumb" class="text-caption text-ink-muted"><a href="{{ route('home') }}" class="hover:text-ink">Home</a> <span aria-hidden="true">/</span> <a href="{{ route('locations.index') }}" class="hover:text-ink">Locations</a> <span aria-hidden="true">/</span> <span aria-current="page">{{ $name }}</span></nav>
    <p class="mt-6 text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">{{ $location ? 'Airport pickup' : ($isOffice ? 'Our office' : 'Delivery to your door') }}</p>
    <h1 class="mt-3 text-[40px] font-semibold leading-[44px] tracking-[-0.03em] text-ink text-balance lg:text-[56px] lg:leading-[60px]">Car rental {{ $location ? 'at' : 'in' }} {{ $name }}{{ $location ? '' : ', FL' }}</h1>
    <p class="mt-4 text-body-l text-ink-secondary">{{ $facts->who() }}
        @if ($location) We bring the car to {{ $name }} so it is waiting when you land. @elseif ($isOffice) Our office is here, so pickup and return cost nothing. @else We bring the car to your hotel, home or vacation rental in {{ $name }}. @endif
    </p>

    <x-site::quick-answer>
        @if ($location)
            {{ $business->name() }} delivers rental cars to {{ $name }}{{ $fee ? " for {$fee} each way" : '' }}. {{ $handoff ?? 'We email you where the car is parked before you land.' }}
            To book, choose {{ strtoupper($code) }} as your pickup place at {{ preg_replace('#^https?://#', '', route('book')) }}, upload your license and sign the agreement online before you fly.
        @elseif ($isOffice)
            Pickup and return at our office at {{ $facts->address() }} are free, and cars start at {{ $cheapest }} a day.
            To book, choose your dates and "Our office" at {{ preg_replace('#^https?://#', '', route('book')) }} and pay in full by card.
        @else
            We deliver rental cars to {{ $name }}{{ $areaFees->isNotEmpty() ? ' for '.$areaFees->pluck('fee.fee')->unique()->join(' or ').' each way, by ZIP code' : '' }}, or you pick up free at our office at {{ $facts->address() }}.
            Cars start at {{ $cheapest }} a day. To book, choose "A spot you choose" and enter your address at {{ preg_replace('#^https?://#', '', route('book')) }}.
        @endif
    </x-site::quick-answer>
    <x-site::last-updated :updated="$updated" />

    <x-site::landing-section title="Where it is" id="map">
        @if ($location?->drive_miles && $location?->drive_minutes)
            <p>{{ $name }} is {{ $location->drive_miles }} miles, about a {{ $location->drive_minutes }}-minute drive from our office at {{ $facts->address() }}.</p>
        @elseif ($isOffice)
            <p>Our office is at {{ $facts->address() }}.</p>
        @endif
        <div data-coast-map x-data="coastDrive(@js($notes))" x-init="setTimeout(() => go('{{ $mapTarget }}'), 700)" class="relative overflow-hidden rounded-[28px] bg-gulf-800 shadow-md">
            {{-- Phones: the map scrolls sideways, so start with this place in view (share of the map's width). --}}
            <div class="drc-coast overflow-x-auto overflow-y-hidden overscroll-x-contain lg:overflow-visible" tabindex="0" aria-label="Coast map, scrolls sideways"
                x-init="if ($el.scrollWidth > $el.clientWidth) $el.scrollLeft = $el.scrollWidth * {{ ['vps' => 0.2, 'dts' => 0.3, 'destin' => 0.3, 'office' => 0.4, 'seaside' => 0.58, 'ecp' => 0.85][$mapTarget] ?? 0.4 }} - $el.clientWidth / 2">
                <x-site::coast-map :codes="array_values(array_filter(['office', $code]))" class="block h-auto w-[900px] max-w-none sm:w-full" />
            </div>
            <div x-show="target" x-cloak class="pointer-events-none absolute bottom-3 left-3 max-w-[calc(100%-24px)] rounded-[18px] bg-surface/95 px-4 py-2.5 shadow-md">
                <p class="text-label-m font-medium text-ink" x-text="(driving ? 'On the way to ' : '') + (note[0] ?? '')"></p>
                <p x-show="!driving" class="text-body-s text-ink-secondary" x-text="note[1] ?? ''"></p>
            </div>
            <p class="sr-only" aria-live="polite" x-text="announce"></p>
        </div>
        <p><a href="{{ $mapsUrl }}" target="_blank" rel="noopener">Open {{ $isOffice ? 'directions to our office' : $name }} in Google Maps</a> (opens in a new tab).</p>
    </x-site::landing-section>

    @if ($location)
        <x-site::landing-section title="How pickup works at {{ strtoupper($code) }}" id="pickup">
            <p>Nobody waits at a counter: the paperwork is done online before your trip, so you walk to the car and drive away.</p>
            <ol class="flex flex-col gap-3">
                @foreach (array_values(array_filter([
                    'Book online and choose '.strtoupper($code).' as your pickup place. You pay the full price by card when you book.',
                    $facts->license(),
                    'Sign the rental agreement online from the link in your email.',
                    $facts->airportDeposit(),
                    'When you are approved, signed and paid, we park the car at the airport and email you that you are good to go: the lot, row and spot, the car\'s make, color and plate, and where to find the keys.',
                    $handoff,
                ])) as $i => $line)
                    <li class="flex gap-3"><span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-ink text-label-s font-semibold text-white">{{ $i + 1 }}</span><span>{{ $line }}</span></li>
                @endforeach
            </ol>
        </x-site::landing-section>

        <x-site::landing-section title="Returning the car at {{ strtoupper($code) }}" id="return">
            <x-site::facts-list :items="[
                $facts->airportDropoff($location),
                'Before your return we email you the drop-off instructions. Our team then collects the car, checks it and releases your deposit hold, less any charges under your rental agreement.',
                $facts->airportAfterHours(),
                $facts->fuel(),
            ]" />
        </x-site::landing-section>
    @elseif ($isOffice)
        <x-site::landing-section title="How pickup works at our office" id="pickup">
            <ol class="flex flex-col gap-3">
                @foreach ($steps as $i => $step)
                    <li class="flex gap-3"><span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-ink text-label-s font-semibold text-white">{{ $i + 1 }}</span><span><strong>{{ $step['title'] }}.</strong> {{ $step['text'] }}</span></li>
                @endforeach
            </ol>
            @if ($facts->hours())<p>{{ $facts->hours() }}</p>@endif
        </x-site::landing-section>
    @else
        <x-site::landing-section title="Delivery to {{ $name }}" id="pickup">
            <p>Delivery is priced by how far your ZIP code is from our office. You see the fee, line by line, before you pay.</p>
            <x-site::facts-list :items="$zips->map(fn ($z) => $z['fee'] ? $z['towns'].' ('.$z['zip'].'): '.$z['fee']['fee'].' to deliver and '.$z['fee']['back'].' to collect, in our '.strtolower($z['fee']['zone']->name).' ring.' : null)->all()" />
            <x-site::facts-list :items="[$facts->deliveryNotice(), $facts->customHandoff(), 'Pickup and return places can differ: for example, have the car delivered to '.$name.' and return it at our office for free.']" />
            @if ($facts->zones()->isNotEmpty())
                <p>Our delivery rings, measured from the office: {{ $facts->zones()->map(fn ($z) => $z->name.' '.$facts::dollars($z->delivery_fee_cents).' each way')->join('; ') }}.</p>
            @endif
        </x-site::landing-section>

        <x-site::landing-section title="How booking works" id="how">
            <ol class="flex flex-col gap-3">
                @foreach ($steps as $i => $step)
                    <li class="flex gap-3"><span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-ink text-label-s font-semibold text-white">{{ $i + 1 }}</span><span><strong>{{ $step['title'] }}.</strong> {{ $step['text'] }}</span></li>
                @endforeach
            </ol>
        </x-site::landing-section>
    @endif

    @unless ($location)
        <x-site::landing-section title="Returning the car" id="return">
            <x-site::facts-list :items="[$facts->afterHours(), $facts->lateReturn(), $facts->fuel(), $facts->notAllowed(), $facts->rentalLength()]" />
        </x-site::landing-section>
    @endunless

    <x-site::landing-section title="Fees and payment" id="fees">
        <x-site::facts-list :items="[
            $location && $fee ? 'Delivery to '.strtoupper($code).' is '.$fee.' and collection is '.$facts::dollars($location->collection_fee_cents ?? $location->deliveryFeeCents()).'.' : null,
            $facts->payment(),
            $location ? $facts->airportDeposit() : $facts->deposit(),
            $facts->taxes(),
            $facts->mileage(),
        ]" />
    </x-site::landing-section>

    <x-site::landing-section title="Cars you can get here" id="cars">
        <p>Every car we rent can be picked up here. Prices are per day, before tax.</p>
        <ul class="grid gap-2 sm:grid-cols-2">
            @foreach ($classesAll as $car)
                @php $carPage = $landing->carSlugForClass($car); @endphp
                <li class="flex justify-between gap-3 rounded-2xl bg-surface px-4 py-3 shadow-sm">
                    @if ($carPage)<a href="{{ route('cars.show', $carPage) }}">{{ $car->displayName() }}</a>@else<span class="font-medium text-ink">{{ $car->displayName() }}</span>@endif
                    <span>{{ \App\Support\Money::format($car->daily_rate_cents, true) }} a day</span>
                </li>
            @endforeach
        </ul>
    </x-site::landing-section>

    <x-site::landing-section title="Good to know" id="good-to-know">
        <x-site::facts-list :items="[$facts->age(), $facts->extraDrivers(), $facts->cancellation(), $facts->contact()]" />
    </x-site::landing-section>

    <x-site::landing-section title="Other places we meet you" id="others">
        <ul class="flex flex-wrap gap-2">
            @foreach (array_diff($landing->placeSlugs(), [$slug]) as $other)
                <li><a href="{{ route('locations.show', $other) }}" class="!no-underline inline-flex rounded-full border border-border-strong bg-surface px-4 py-2 text-label-m">{{ \App\Domain\Site\Seo\LandingPages::PLACES[$other]['name'] }}</a></li>
            @endforeach
        </ul>
    </x-site::landing-section>

    <div class="mt-12 flex flex-col gap-3 sm:flex-row">
        <x-site::button :href="route('book', $code ? ['pickup_place' => $code, 'return_place' => $code] : [])" size="lg">See cars and prices</x-site::button>
    </div>
</x-site::page>
