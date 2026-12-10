{{--
  Delivery & pickup (Figma "Delivery · Desktop 1440" 487:177, "Delivery · Mobile 390" 493:496).
  Places, fees and notice come from rule 15 and Settings › Places. The coast map is drawn from real coordinates;
  pointing at a place lights up its route (Alpine `active`); clicking any place drives the car there from our office (`coastDrive`).
--}}
@php
    $office = collect($places)->firstWhere('code', 'office');
    $others = array_values(array_filter($places, fn ($p) => $p['code'] !== 'office'));
    $airports = array_values(array_filter($places, fn ($p) => $p['icon'] === 'airport'));
    $paid = [];
    if ($airports !== []) {
        $paid[] = collect($airports)->map(fn ($a) => strtoupper($a['code']))->join(', ', ' and ').(count($airports) > 1 ? ' airports' : ' airport');
    }
    if (in_array('custom', $codes, true)) {
        $paid[] = 'a spot you choose in our area';
    }
    $intro = ($office ? 'Pickup and return at our Miramar Beach office are free.' : 'Pickup in Miramar Beach.')
        .($paid !== [] ? ' We also bring the car to '.collect($paid)->join(' or ').' and collect it there, for a fee each way.' : '');
    $legend = [
        'office' => 'Free · Miramar Beach',
        'vps' => 'Across the Mid-Bay Bridge',
        'dts' => 'In Destin',
        'ecp' => 'East along US 98',
        'custom' => 'Your hotel, home or rental',
    ];
    // What the map says when the car arrives. Places use their real fee; towns never promise delivery.
    $ask = 'Enter your address when you book to see if we deliver there, and the fee.';
    $notes = ['office' => ['Our office, Miramar Beach', 'Pickup and return here are free.']];
    foreach ($others as $p) {
        $notes[$p['code']] = $p['code'] === 'custom'
            ? ['A spot you choose', 'Your hotel, home or rental in our area. Delivery and collection: '.lcfirst($p['fee']).'.']
            : [$p['title'], 'Delivery and collection: '.lcfirst($p['fee']).'.'];
    }
    foreach (['Fort Walton Beach', 'Destin', 'Niceville', 'Santa Rosa Beach', 'Freeport', 'Seaside', 'Panama City Beach', 'Panama City'] as $town) {
        $notes[\Illuminate\Support\Str::slug($town)] = [$town, $ask];
    }
    $notes['gulf'] = ['Gulf of Mexico', 'The beach is just south of our office.'];
    $notes['bay'] = ['Choctawhatchee Bay', 'On the bay side of US 98. '.$ask];
    $notes['west-bay'] = ['West Bay', $ask];
    $notes['us98'] = ['US 98', 'The coast road that links every place we meet you.'];
@endphp
<x-site::page title="Delivery & pickup" description="Free pickup at our Miramar Beach office, or delivery to VPS, ECP and DTS airports and to a spot you choose on the Emerald Coast." wide>
    <div x-data="coastDrive(@js($notes))">
        {{-- 01 Hero --}}
        <section class="mx-auto max-w-[1440px] px-5 pb-8 pt-4 lg:px-20 lg:pb-12 lg:pt-[72px]" aria-labelledby="delivery-title">
            <div class="flex max-w-[760px] flex-col gap-4 lg:gap-6">
                <p class="drc-step-in text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Delivery &amp; pickup</p>
                <h1 id="delivery-title" class="drc-step-in text-[44px] font-semibold leading-[46px] tracking-[-0.04em] text-ink text-balance [animation-delay:80ms] lg:text-[64px] lg:leading-[64px]">We meet you <span class="text-gulf-deep">where your trip starts.</span></h1>
                <p class="drc-step-in max-w-[560px] text-body-m text-ink-secondary [animation-delay:160ms] lg:text-body-l">
                    {{ $intro }}
                </p>
                <x-site::last-updated class="!mt-0" />
                <div class="drc-step-in flex flex-col gap-2.5 [animation-delay:240ms] sm:flex-row lg:gap-3">
                    <x-site::button :href="route('book')" size="lg">Find a car</x-site::button>
                    @if ($business->phone())
                        <a href="tel:{{ $business->phoneE164() }}" class="drc-press flex h-[52px] items-center justify-center gap-2 rounded-full border-[1.5px] border-border-strong bg-surface px-7 text-button-l font-semibold text-ink hover:bg-subtle">Call {{ $business->phone() }}</a>
                    @endif
                </div>
                <ul class="drc-step-in hidden flex-wrap gap-5 text-label-s font-medium text-ink-secondary [animation-delay:320ms] lg:flex">
                    @if ($office)<li class="flex items-center gap-1.5"><x-site-check class="size-4 text-gulf-deep" aria-hidden="true" />Free at our office</li>@endif
                    @if ($airports !== [])<li class="flex items-center gap-1.5"><x-site-check class="size-4 text-gulf-deep" aria-hidden="true" />Airport delivery</li>@endif
                    <li class="flex items-center gap-1.5"><x-site-check class="size-4 text-gulf-deep" aria-hidden="true" />Pickup and return can differ</li>
                </ul>
            </div>
        </section>

        {{-- 02 Our area: the coast map --}}
        <section class="mx-auto max-w-[1440px] lg:px-20 lg:pb-24" aria-labelledby="area-title">
            <h2 id="area-title" class="sr-only">Our area</h2>
            <div class="relative overflow-hidden bg-gulf-800 lg:rounded-[32px] lg:shadow-md" x-reveal>
                <div class="drc-coast h-[420px] overflow-x-auto overflow-y-hidden overscroll-x-contain lg:h-auto lg:overflow-visible" x-init="if (window.innerWidth < 1024) $el.scrollLeft = $el.scrollWidth * 0.32 - $el.clientWidth / 2" tabindex="0" aria-label="Coast map, scrolls sideways">
                    <x-site::coast-map :codes="$codes" class="-mt-4 block h-auto w-[1000px] max-w-none lg:mt-0 lg:w-full" />
                </div>
                <p class="pointer-events-none absolute right-3 top-3 rounded-full bg-ink/90 px-3 py-1.5 text-caption font-medium text-on-deep-soft lg:hidden">Drag to explore the coast →</p>
                <p x-show="!target" class="absolute left-6 top-6 hidden rounded-full bg-ink/90 px-3 py-1.5 text-caption font-medium text-on-deep-soft lg:block">Tap a place and we drive the car there from our Miramar Beach office</p>
                {{-- Where the car went (and what that place means), for everyone and for screen readers --}}
                <div x-show="target" x-cloak x-transition.opacity.duration.300ms class="drc-map-status pointer-events-none absolute bottom-3 left-3 z-10 flex max-w-[min(400px,calc(100%-24px))] items-start gap-3 rounded-[20px] bg-surface/95 px-4 py-3 shadow-md backdrop-blur lg:bottom-auto lg:left-auto lg:right-6 lg:top-6">
                    <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-gulf text-ink"><x-site-car class="size-4" aria-hidden="true" /></span>
                    <span class="flex min-w-0 flex-col">
                        <span class="text-label-m font-medium text-ink" x-text="(driving ? 'On the way to ' : '') + (note[0] ?? '')"></span>
                        <span x-show="!driving" class="text-body-s text-ink-secondary" x-text="note[1] ?? ''"></span>
                    </span>
                </div>
                <p class="sr-only" aria-live="polite" x-text="announce"></p>
                <div class="absolute inset-x-6 bottom-6 hidden items-end justify-between gap-6 lg:flex">
                    <div class="flex flex-col gap-1 rounded-[20px] bg-surface/95 px-5 py-4 shadow-md backdrop-blur">
                        <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Our area</p>
                        <p class="text-h4 font-semibold text-ink">Where we meet you</p>
                    </div>
                    <ul class="flex flex-wrap justify-end gap-2" aria-label="Drive to a place on the map">
                        @foreach ($places as $p)
                            <li>
                                <button type="button" @mouseenter="hover = '{{ $p['code'] }}'" @mouseleave="hover = null" @focus="hover = '{{ $p['code'] }}'" @blur="hover = null" @click="go('{{ $p['code'] }}')" :aria-pressed="(target === '{{ $p['code'] }}').toString()"
                                    class="drc-press flex items-center gap-2.5 rounded-full py-1.5 pl-1.5 pr-4 text-left shadow-md transition-colors duration-quick ease-standard" :class="(active === '{{ $p['code'] }}' || target === '{{ $p['code'] }}') ? 'bg-gulf' : 'bg-surface hover:bg-brand-soft'">
                                    <span class="flex size-8 items-center justify-center rounded-full transition-colors duration-quick" :class="(active === '{{ $p['code'] }}' || target === '{{ $p['code'] }}') ? 'bg-ink text-gulf' : 'bg-brand-soft text-gulf-deep'"><x-dynamic-component :component="'site-'.$p['icon']" class="size-4" aria-hidden="true" /></span>
                                    <span class="flex flex-col leading-tight"><span class="text-label-s font-medium text-ink">{{ $p['code'] === 'custom' ? 'A spot you choose' : $p['title'] }}</span><span class="text-caption text-ink-secondary">{{ $legend[$p['code']] ?? $p['subtitle'] }}</span></span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </section>

        {{-- 03 Places --}}
        <section class="mx-auto flex max-w-[1440px] flex-col gap-6 px-5 pt-10 lg:gap-10 lg:px-20 lg:pt-6" aria-labelledby="places-title">
            <div class="flex flex-col gap-3" x-reveal>
                <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Places</p>
                <h2 id="places-title" class="text-[30px] font-semibold leading-[36px] tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[46px]">Pick up here. Return there.</h2>
                <p class="max-w-[640px] text-body-m text-ink-secondary lg:text-body-l">Pickup and return places can differ. You see every fee, line by line, before you pay.</p>
            </div>
            <ul class="grid gap-3 lg:grid-cols-6 lg:gap-6">
                @if ($office)
                    <li class="flex flex-col gap-4 rounded-[24px] border-[1.5px] border-gulf bg-brand-soft p-4 lg:col-span-4 lg:gap-5 lg:p-7" x-reveal style="--i:0" @mouseenter="hover = 'office'" @mouseleave="hover = null">
                        <div class="flex items-center gap-3.5 lg:gap-4">
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-surface lg:size-[52px]"><x-site-home class="size-5 text-gulf-deep lg:size-[22px]" aria-hidden="true" /></span>
                            <div class="flex min-w-0 flex-1 flex-col">
                                <h3 class="flex items-center gap-2.5 text-label-m font-medium text-ink lg:text-h3 lg:font-semibold">{{ $office['title'] }} <span class="rounded-full bg-gulf px-3 py-1 text-label-s font-medium text-ink">Free</span></h3>
                                <p class="text-caption text-ink-secondary lg:text-body-s">{{ $business->addressOneLine() }}</p>
                            </div>
                        </div>
                        <div class="hidden items-center justify-between border-t border-border pt-4 lg:flex">
                            <span class="text-label-s font-medium text-ink-secondary">Pickup and return</span>
                            <span class="text-[22px] font-semibold leading-7 text-ink">{{ $office['fee'] }}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <a href="{{ $business->directionsUrl() }}" target="_blank" rel="noopener" class="drc-press group flex items-center gap-1.5 rounded-full border-[1.5px] border-border-strong bg-surface px-4 py-2.5 text-label-m font-medium text-ink hover:bg-subtle">Get directions <x-site-arrow-right class="size-4 transition-transform duration-quick group-hover:translate-x-0.5" aria-hidden="true" /><span class="sr-only">(opens Google Maps)</span></a>
                            @if ($business->phone())<a href="tel:{{ $business->phoneE164() }}" class="flex items-center gap-2 text-body-s text-ink-secondary hover:text-ink"><x-site-phone class="size-4" aria-hidden="true" />Call or text {{ $business->phone() }}</a>@endif
                        </div>
                    </li>
                @endif
                @foreach ($others as $i => $p)
                    <li class="flex flex-col gap-4 rounded-[24px] bg-surface p-4 shadow-sm transition-shadow duration-quick ease-standard hover:shadow-md lg:col-span-2 lg:gap-5 lg:p-7"
                        x-reveal style="--i: {{ $i + 1 }}" @mouseenter="hover = '{{ $p['code'] }}'" @mouseleave="hover = null">
                        <div class="flex items-center gap-3.5 lg:gap-4">
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-brand-soft lg:size-[52px]"><x-dynamic-component :component="'site-'.$p['icon']" class="size-5 text-gulf-deep lg:size-[22px]" aria-hidden="true" /></span>
                            <div class="flex min-w-0 flex-1 flex-col">
                                <h3 class="text-label-m font-medium text-ink lg:text-h3 lg:font-semibold">{{ $p['code'] === 'custom' ? 'A spot you choose' : $p['title'] }}</h3>
                                <p class="text-caption text-ink-secondary lg:text-body-s">{{ $p['subtitle'] }}</p>
                            </div>
                            <span class="text-right text-label-s font-medium text-ink-secondary lg:hidden">{{ $p['fee'] }}</span>
                        </div>
                        <div class="mt-auto hidden items-center justify-between gap-3 border-t border-border pt-4 lg:flex">
                            <span class="text-label-s font-medium text-ink-secondary">{{ $p['icon'] === 'airport' ? 'Delivery and collection' : 'Delivery and collection, by address' }}</span>
                            <span @class(['text-right font-semibold text-ink', 'text-[22px] leading-7' => str_starts_with($p['fee'], '$'), 'text-label-m' => ! str_starts_with($p['fee'], '$')])>{{ $p['fee'] }}</span>
                        </div>
                    </li>
                @endforeach
            </ul>
            {{-- Guides per place (SEO part 3): how pickup works there, fees and the map. --}}
            @php $landing = app(\App\Domain\Site\Seo\LandingPages::class); @endphp
            <nav aria-label="Place guides" class="flex flex-col gap-3" x-reveal>
                <p class="text-label-m font-medium text-ink">Guides for each place</p>
                <ul class="flex flex-wrap gap-2">
                    @foreach ($landing->placeSlugs() as $slug)
                        <li><a href="{{ route('locations.show', $slug) }}" class="drc-press inline-flex rounded-full border border-border-strong bg-surface px-4 py-2 text-label-m font-medium text-ink hover:bg-brand-soft">{{ \App\Domain\Site\Seo\LandingPages::PLACES[$slug]['name'] }}</a></li>
                    @endforeach
                </ul>
            </nav>
        </section>
    </div>

    {{-- 04 How delivery works: the car drives the road as the steps come into view --}}
    <section class="mx-auto flex max-w-[1440px] flex-col gap-6 px-5 pt-16 lg:gap-10 lg:px-20 lg:pt-28" aria-labelledby="how-title">
        <div class="flex flex-col gap-3" x-reveal>
            <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Step by step</p>
            <h2 id="how-title" class="text-[30px] font-semibold leading-[36px] tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[46px]">{{ $airports !== [] ? 'How airport pickup works' : 'How pickup works' }}</h2>
            @if ($airports !== [])
                <p class="max-w-[680px] text-body-m text-ink-secondary lg:text-body-l">Airport pickup is self-service: the car waits for you in airport parking and the paperwork is done before you land. No photos needed: our team does the inspection. @if ($office)At our office we meet you in person.@endif</p>
            @endif
        </div>
        @php
            $steps = $airports !== [] ? [
                ['calendar', 'Book online', 'Choose dates, a car and your airport. You pay in full when you book.'],
                ['sign', 'Paperwork done online', 'Upload your license'.($insuranceCard ? ' and insurance card' : '').'. Our team approves it by hand, you sign the rental agreement online and the booking is paid in full.'],
                ['message', 'You are good to go', 'We park the car at the airport and email you where the car is parked and where to find the keys: the lot, row and spot, the car’s color and plate, and any code.'],
                ['map-pin', 'Drop off the same way', 'We email drop-off instructions before your return. Park, leave the keys where they say and tap “Car dropped off” in Manage My Booking. We inspect the car, then release your deposit hold.'],
            ] : [
                ['calendar', 'Book online', 'Choose dates and a car. You pay in full when you book.'],
                ['message', 'We confirm the details', 'You get an email with your booking number and what to bring.'],
                ['file', 'Meet, check, drive', 'Show the license you uploaded, sign and drive.'],
                ['map-pin', 'Return to our office', 'Bring it back and we check it with you.'],
            ];
        @endphp
        <div x-reveal class="drc-trip">
            <div class="relative mb-6 hidden h-10 lg:block" aria-hidden="true">
                <div class="absolute inset-x-[50px] top-[18px] h-1 rounded-full bg-border"></div>
                <div class="drc-road absolute left-[50px] right-[50px] top-[18px] h-1 rounded-full bg-gulf"></div>
                @foreach ($steps as $i => $s)
                    <span class="drc-step-disc absolute top-0 flex size-10 -translate-x-1/2 items-center justify-center rounded-full bg-brand-soft text-label-m font-medium text-gulf-deep" style="left: calc(50px + (100% - 100px) * {{ $i / 3 }}); --d: {{ 0.08 + $i * 0.55 }}s">{{ $i + 1 }}</span>
                @endforeach
                <div class="absolute inset-x-[32px] top-0.5 overflow-hidden"><div class="drc-road-car flex justify-end"><span class="flex size-9 items-center justify-center rounded-full bg-gulf shadow-md"><x-site-car class="size-[18px] text-ink" /></span></div></div>
            </div>
            <ol class="grid gap-0 lg:grid-cols-4 lg:gap-6">
                @foreach ($steps as $i => [$icon, $title, $text])
                    <li class="flex gap-3.5 lg:flex-col lg:gap-3.5 lg:rounded-[24px] lg:bg-surface lg:p-6 lg:shadow-sm" x-reveal style="--i: {{ $i }}">
                        <span class="flex flex-col items-center lg:hidden" aria-hidden="true">
                            <span @class(['flex size-8 items-center justify-center rounded-full text-label-s font-medium', 'bg-gulf text-ink' => $i === 0, 'bg-brand-soft text-gulf-deep' => $i > 0])>{{ $i + 1 }}</span>
                            @if (! $loop->last)<span class="w-0.5 flex-1 bg-border"></span>@endif
                        </span>
                        <span class="hidden size-12 items-center justify-center rounded-full bg-brand-soft lg:flex"><x-dynamic-component :component="'site-'.$icon" class="size-[22px] text-gulf-deep" aria-hidden="true" /></span>
                        <div class="flex flex-col gap-1 pb-5 pt-1 lg:gap-3.5 lg:p-0">
                            <h3 class="text-label-m font-medium text-ink lg:text-h4 lg:font-semibold"><span class="sr-only">Step {{ $i + 1 }}: </span>{{ $title }}</h3>
                            <p class="text-body-s text-ink-secondary">{{ $text }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- 05 Good to know --}}
    <section class="mx-auto flex max-w-[1440px] flex-col gap-6 px-5 pt-12 lg:gap-8 lg:px-20 lg:pt-28" aria-labelledby="good-title">
        <h2 id="good-title" class="text-[28px] font-semibold leading-[34px] tracking-[-0.03em] text-ink lg:text-[32px] lg:leading-[38px]" x-reveal>Good to know</h2>
        <ul class="grid gap-3 lg:grid-cols-3 lg:gap-6">
            <li class="flex flex-col gap-3 rounded-[24px] bg-subtle p-5 lg:p-6" x-reveal style="--i:0">
                <span class="flex size-11 items-center justify-center rounded-full bg-surface"><x-site-clock class="size-5 text-gulf-deep" aria-hidden="true" /></span>
                <h3 class="text-h4 font-semibold text-ink">Book ahead</h3>
                <p class="text-body-s text-ink-secondary">
                    @if ($notice !== null)Book a delivery at least {{ $notice }} hours before pickup. Pickups at our office can be sooner.@else Call or text us to plan a delivery. Pickups at our office can be sooner.@endif
                </p>
            </li>
            <li class="flex flex-col gap-3 rounded-[24px] bg-subtle p-5 lg:p-6" x-reveal style="--i:1">
                <span class="flex size-11 items-center justify-center rounded-full bg-surface"><x-site-delivery class="size-5 text-gulf-deep" aria-hidden="true" /></span>
                <h3 class="text-h4 font-semibold text-ink">Return somewhere else</h3>
                <p class="text-body-s text-ink-secondary">Return to any place we offer. At our office it is free; elsewhere delivery and collection are each a fee, shown as separate lines before you pay.</p>
            </li>
            <li class="flex flex-col gap-3 rounded-[24px] bg-subtle p-5 lg:p-6" x-reveal style="--i:2">
                <span class="flex size-11 items-center justify-center rounded-full bg-surface"><x-site-phone class="size-5 text-gulf-deep" aria-hidden="true" /></span>
                <h3 class="text-h4 font-semibold text-ink">Another spot?</h3>
                <p class="text-body-s text-ink-secondary">
                    @if ($business->phone())Call or text us at <a href="tel:{{ $business->phoneE164() }}" class="font-medium text-ink underline-offset-4 hover:underline">{{ $business->phone() }}</a> and we will check it for you.@else Contact us and we will check it for you.@endif
                </p>
            </li>
        </ul>
    </section>

    {{-- 06 Delivery questions --}}
    <section class="mx-auto flex max-w-[1440px] flex-col gap-5 px-5 pb-16 pt-12 lg:flex-row lg:gap-16 lg:px-20 lg:pb-28 lg:pt-28" aria-labelledby="dq-title">
        <div class="flex shrink-0 flex-col gap-4 lg:w-[360px]" x-reveal>
            <p class="hidden text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep lg:block">Questions</p>
            <h2 id="dq-title" class="text-[28px] font-semibold leading-[34px] tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[46px]">Delivery questions</h2>
            <a href="{{ route('faq') }}" class="group hidden w-fit items-center gap-1.5 text-label-m font-medium text-gulf-deep lg:flex">All questions <x-site-arrow-right class="size-4 transition-transform duration-quick group-hover:translate-x-0.5" aria-hidden="true" /></a>
        </div>
        <x-site::faq-list :faqs="$faqs" prefix="delivery" :open="'delivery-'.\Illuminate\Support\Str::slug($faqs[0]->question)" class="flex-1" x-reveal />
        <a href="{{ route('faq') }}" class="drc-press flex h-12 items-center justify-center rounded-full border-[1.5px] border-border-strong text-button-m font-semibold text-ink lg:hidden">All questions</a>
    </section>

    @include('site.info.cta')
</x-site::page>
