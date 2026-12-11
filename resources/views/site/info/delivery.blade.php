{{--
  Delivery & pickup (Figma "Delivery · Desktop 1440" 487:177, "Delivery · Mobile 390" 493:496).
  Kept simple (owner, Dec 10): no fees, no payment steps and nothing internal about the airport handoff;
  every fee is shown line by line when booking. Places and notice come from rule 15 and Settings › Places. The coast map is drawn from real coordinates;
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
        .($paid !== [] ? ' We also bring the car to '.collect($paid)->join(' or ').', and collect it there when your trip ends.' : '');
    $legend = [
        'office' => 'Free · Miramar Beach',
        'vps' => 'Across the Mid-Bay Bridge',
        'dts' => 'In Destin',
        'ecp' => 'East along US 98',
        'custom' => 'Your hotel, home or rental',
    ];
    // What the map says when the car arrives. Places use their real fee; towns never promise delivery.
    $ask = 'Enter your address when you book to see if we deliver there.';
    $notes = ['office' => ['Our office, Miramar Beach', 'Pickup and return here are free.']];
    foreach ($others as $p) {
        $notes[$p['code']] = $p['code'] === 'custom'
            ? ['A spot you choose', 'Your hotel, home or rental in our area.']
            : [$p['title'], 'One of our team gives you the keys.'];
    }
    foreach (['Fort Walton Beach', 'Destin', 'Niceville', 'Santa Rosa Beach', 'Freeport', 'Seaside', 'Panama City Beach', 'Panama City'] as $town) {
        $notes[\Illuminate\Support\Str::slug($town)] = [$town, $ask];
    }
    $notes['gulf'] = ['Gulf of Mexico', 'The beach is just south of our office.'];
    $notes['bay'] = ['Choctawhatchee Bay', 'On the bay side of US 98. '.$ask];
    $notes['west-bay'] = ['West Bay', $ask];
    $notes['us98'] = ['US 98', 'The coast road that links every place we meet you.'];

    $landing = app(\App\Domain\Site\Seo\LandingPages::class);
    $cards = collect($places)->map(fn ($p) => [
        'code' => $p['code'],
        'icon' => $p['icon'],
        'title' => $p['code'] === 'custom' ? 'A spot you choose' : $p['title'],
        'text' => match (true) {
            $p['code'] === 'office' => 'Pickup and return here are free.',
            $p['code'] === 'custom' => 'Your hotel, home or vacation rental.',
            default => 'One of our team meets you there.',
        },
        'href' => route('locations.show', match ($p['code']) {
            'office' => 'miramar-beach',
            'custom' => '30a',
            default => $landing->slugForLocation($p['code']) ?? 'miramar-beach',
        }),
    ])->all();

    $steps = [
        ['calendar', 'Book online', 'Choose your dates, a car and where we meet you.'],
        ['sign', 'Paperwork done online', 'Upload your license'.($insuranceCard ? ' and insurance card' : '').'. Our team checks it and you sign online.'],
        ['user', 'Meet and drive', $airports !== []
            ? 'At the airport, one of our team gives you the keys.'.($office ? ' At our office we meet you in person.' : '')
            : 'We meet you in person, give you the keys and you are on your way.'],
    ];

    // Questions on this page: nothing about prices and nothing internal about the airport handoff.
    $hidden = '/\$\d|lot, row|where the keys|self-service|good to go|Car dropped off|paid in full|pay in full/i';
    $faqs = array_values(array_filter($faqs, fn ($f) => ! preg_match($hidden, $f->question.' '.$f->answer)));
@endphp
<x-site::page title="Delivery & pickup" description="Free pickup at our Miramar Beach office, or delivery to VPS, ECP and DTS airports and to a spot you choose on the Emerald Coast." wide>
    <div x-data="coastDrive(@js($notes))">
        {{-- 01 Header: simple text, like the location pages. --}}
        <section class="mx-auto max-w-[1440px] px-5 pb-8 pt-4 lg:px-20 lg:pb-12 lg:pt-14" aria-labelledby="delivery-title">
            <div class="flex max-w-[760px] flex-col">
                <p class="inline-flex w-fit items-center gap-2 rounded-full bg-brand-soft px-3.5 py-2 text-label-s font-medium text-gulf-deep lg:text-label-m"><x-site-delivery class="size-4" aria-hidden="true" />Delivery &amp; pickup</p>
                <h1 id="delivery-title" class="mt-4 text-[36px] font-semibold leading-[40px] tracking-[-0.03em] text-ink text-balance lg:mt-5 lg:text-[56px] lg:leading-[60px]"><x-site::seo-h1>We meet you <span class="text-gulf-deep">where your trip starts.</span></x-site::seo-h1></h1>
                <p class="mt-4 max-w-[600px] text-body-m text-ink-secondary lg:text-body-l">{{ $intro }}</p>
                <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                    <x-site::button :href="route('book')" size="lg">Find a car</x-site::button>
                    @if ($business->phone())
                        <a href="tel:{{ $business->phoneE164() }}" class="drc-press inline-flex h-[52px] items-center justify-center gap-2 rounded-full border-[1.5px] border-border-strong bg-surface px-6 text-button-m font-semibold text-ink hover:bg-subtle"><x-site-phone class="size-5 text-gulf-deep" aria-hidden="true" />Call or text {{ $business->phone() }}</a>
                    @endif
                </div>
                <ul class="mt-5 flex flex-wrap gap-x-5 gap-y-2">
                    @if ($office)<li class="flex items-center gap-1.5 text-label-s font-medium text-ink-secondary"><x-site-check class="size-4 text-gulf-deep" aria-hidden="true" />Free at our office</li>@endif
                    @if ($airports !== [])<li class="flex items-center gap-1.5 text-label-s font-medium text-ink-secondary"><x-site-check class="size-4 text-gulf-deep" aria-hidden="true" />We meet you at the airport</li>@endif
                    <li class="flex items-center gap-1.5 text-label-s font-medium text-ink-secondary"><x-site-check class="size-4 text-gulf-deep" aria-hidden="true" />Pickup and return can differ</li>
                </ul>
            </div>
        </section>

        {{-- Direct answer and facts (SEO phase 2) --}}
        <div class="mx-auto max-w-[1440px] px-5 pb-10 lg:px-20 lg:pb-16"><x-site::quick-answer class="!mt-0" /></div>

        {{-- 02 Our area: the coast map --}}
        <section class="mx-auto max-w-[1440px] lg:px-20 lg:pb-24" aria-labelledby="area-title">
            <h2 id="area-title" class="sr-only">Where do you deliver?</h2>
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

        {{-- 03 Places: no fees, each one opens its own page. --}}
        <section class="mx-auto flex max-w-[1440px] flex-col gap-6 px-5 pt-12 lg:gap-8 lg:px-20 lg:pt-6" aria-labelledby="places-title">
            <div class="flex flex-col gap-3" x-reveal>
                <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Places</p>
                <h2 id="places-title" class="text-[28px] font-semibold leading-[34px] tracking-[-0.03em] text-ink lg:text-[36px] lg:leading-[42px]">Can I pick up in one place and return in another?</h2>
            </div>
            <ul @class(['grid gap-3 sm:grid-cols-2 lg:gap-4', 'lg:grid-cols-5' => count($cards) === 5, 'lg:grid-cols-4' => count($cards) === 4, 'lg:grid-cols-3' => count($cards) <= 3])>
                @foreach ($cards as $i => $c)
                    <li data-place-card x-reveal style="--i: {{ $i }}" @mouseenter="hover = '{{ $c['code'] }}'" @mouseleave="hover = null"
                        @class(['group relative flex items-center gap-3.5 rounded-[24px] border p-4 transition-colors duration-quick ease-standard hover:border-gulf lg:flex-col lg:items-start lg:gap-4 lg:p-6', 'border-gulf bg-brand-soft' => $c['code'] === 'office', 'border-border bg-surface' => $c['code'] !== 'office'])>
                        <span @class(['flex size-11 shrink-0 items-center justify-center rounded-2xl text-gulf-deep lg:size-12', 'bg-surface' => $c['code'] === 'office', 'bg-brand-soft' => $c['code'] !== 'office'])><x-dynamic-component :component="'site-'.$c['icon']" class="size-5" aria-hidden="true" /></span>
                        <span class="flex min-w-0 flex-1 flex-col gap-0.5 lg:gap-1">
                            <span class="flex items-center gap-2">
                                <a href="{{ $c['href'] }}" class="text-label-m font-semibold text-ink after:absolute after:inset-0 lg:text-h4">{{ $c['title'] }}</a>
                                @if ($c['code'] === 'office')<span class="rounded-full bg-gulf px-2.5 py-0.5 text-caption font-semibold text-ink">Free</span>@endif
                            </span>
                            <span class="text-body-s text-ink-secondary">{{ $c['text'] }}</span>
                        </span>
                        <x-site-arrow-right class="size-4 shrink-0 text-gulf-deep transition-transform duration-quick group-hover:translate-x-0.5 lg:hidden" aria-hidden="true" />
                    </li>
                @endforeach
            </ul>
            <p class="flex items-start gap-2 text-body-s text-ink-secondary" x-reveal><x-site-clock class="mt-0.5 size-4 shrink-0 text-gulf-deep" aria-hidden="true" /><span>
                @if ($notice !== null)Book a delivery at least {{ $notice }} hours before pickup. Pickups at our office can be sooner.@else Call or text us to plan a delivery. Pickups at our office can be sooner.@endif
                @if ($business->phone()) Another spot? Call or text <a href="tel:{{ $business->phoneE164() }}" class="font-medium text-ink underline-offset-4 hover:underline">{{ $business->phone() }}</a>.@endif
            </span></p>
        </section>
    </div>

    {{-- 04 Three short steps, nothing about paying. --}}
    <section class="mx-auto flex max-w-[1440px] flex-col gap-6 px-5 pt-16 lg:gap-8 lg:px-20 lg:pt-24" aria-labelledby="how-title">
        <div class="flex flex-col gap-3" x-reveal>
            <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">How it works</p>
            <h2 id="how-title" class="text-[28px] font-semibold leading-[34px] tracking-[-0.03em] text-ink lg:text-[36px] lg:leading-[42px]">How does delivery work?</h2>
        </div>
        <ol class="grid gap-4 lg:grid-cols-3 lg:gap-5">
            @foreach ($steps as $i => [$icon, $title, $text])
                <li data-step class="flex gap-4 rounded-[24px] border border-border bg-surface p-5 lg:flex-col lg:gap-3.5 lg:rounded-[28px] lg:p-8" x-reveal style="--i: {{ $i }}">
                    <div class="flex shrink-0 items-center justify-between">
                        <span class="flex size-12 items-center justify-center rounded-[16px] bg-brand-soft text-gulf-deep lg:size-14 lg:rounded-[18px]"><x-dynamic-component :component="'site-'.$icon" class="size-6" aria-hidden="true" /></span>
                        <span class="hidden text-[48px] font-semibold leading-none tracking-[-0.03em] text-border lg:block" aria-hidden="true">0{{ $i + 1 }}</span>
                    </div>
                    <div class="flex flex-col gap-1 lg:gap-3.5">
                        <h3 class="text-label-m font-semibold text-ink lg:text-h4"><span class="sr-only">Step {{ $i + 1 }}: </span>{{ $title }}</h3>
                        <p class="text-body-s text-ink-secondary lg:text-body-m">{{ $text }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- 06 Delivery questions --}}
    <section class="mx-auto flex max-w-[1440px] flex-col gap-5 px-5 pb-16 pt-16 lg:flex-row lg:gap-16 lg:px-20 lg:pb-24 lg:pt-24" aria-labelledby="dq-title">
        <div class="flex shrink-0 flex-col gap-4 lg:w-[360px]" x-reveal>
            <p class="hidden text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep lg:block">Questions</p>
            <h2 id="dq-title" class="text-[28px] font-semibold leading-[34px] tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[46px]">What do people ask about delivery?</h2>
            <a href="{{ route('faq') }}" class="group hidden w-fit items-center gap-1.5 text-label-m font-medium text-gulf-deep lg:flex">All questions <x-site-arrow-right class="size-4 transition-transform duration-quick group-hover:translate-x-0.5" aria-hidden="true" /></a>
        </div>
        @if ($faqs !== [])
            <x-site::faq-list :faqs="$faqs" prefix="delivery" class="flex-1" x-reveal />
        @endif
        <a href="{{ route('faq') }}" class="drc-press flex h-12 items-center justify-center rounded-full border-[1.5px] border-border-strong text-button-m font-semibold text-ink lg:hidden">All questions</a>
    </section>

    @include('site.info.cta')
</x-site::page>
