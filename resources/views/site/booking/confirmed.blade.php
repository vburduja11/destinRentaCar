{{-- Step 8 · Confirmation (Figma 316:1961 desktop, 325:2065 mobile). Reached only by a signed link. --}}
@php
    use App\Support\LocalTime;
    use App\Support\Money;
    $class = $reservation->vehicleClass;
    $pickupPlace = $reservation->pickupLocation;
    $airport = $pickupPlace !== null && in_array($pickupPlace->code, ['vps', 'ecp', 'dts'], true);
    $office = $pickupPlace !== null && $pickupPlace->code === 'office';
    $where = $pickupPlace->name ?? trim(($reservation->pickup_address ? $reservation->pickup_address.', ' : '').'ZIP '.$reservation->pickup_zip);
    $returnWhere = $reservation->returnLocation->name ?? trim(($reservation->return_address ? $reservation->return_address.', ' : '').'ZIP '.$reservation->return_zip);
    $cardLabel = $payment?->card()?->label();
    $card = 'flex flex-col gap-4 rounded-[28px] bg-surface p-6 shadow-sm';
    $icon = 'flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-soft text-gulf-deep';
    mt_srand(7); // the same confetti every time
@endphp
<x-site-layout :title="'Booking '.$reservation->number.' confirmed · '.$business->name()">
<div class="min-h-dvh bg-bg">
    @include('site.booking.parts.stepper', ['current' => 8, 'signed' => $agreement?->isSigned() ?? false])

    {{-- Analytics (SEO part 6): the purchase and its value; GA4 drops repeats of the same transaction_id. --}}
    <main id="main" class="mx-auto flex w-full max-w-[1040px] flex-col gap-6 px-4 pb-20 pt-6 lg:pt-10" data-track-view="purchase" data-track-transaction-id="{{ $reservation->number }}" data-track-value="{{ ($payment?->amount_cents ?? $reservation->total_cents ?? 0) / 100 }}" data-track-currency="USD">
        <section class="drc-step-in relative isolate flex flex-col items-center gap-4 overflow-hidden rounded-[28px] bg-surface px-6 py-10 text-center shadow-md" aria-labelledby="done-title">
            {{-- Booked celebration (D7 signature moment): sand, sea and sun confetti; the car drives across behind the title. Decorative. --}}
            <div data-moment="booked" class="pointer-events-none absolute inset-0 -z-10 overflow-hidden" aria-hidden="true">
                <div class="drc-booked-car absolute left-0 top-[132px] w-32 opacity-25"><x-site::car-drawing class="w-full" /></div>
            </div>
            {{-- Confetti bursts from the check, then falls over the whole page (fixed layer, gone after ~3.5 s). --}}
            <div class="pointer-events-none fixed inset-0 z-40 overflow-hidden" aria-hidden="true">
                @foreach (range(1, 70) as $i)
                    @php
                        $angle = deg2rad(mt_rand(200, 340));
                        $power = mt_rand(140, 420);
                        $color = ['#00D1A8', '#007A66', '#F2B33D', '#FF7A59', '#4FB3E8', '#F4E4C1'][$i % 6];
                        $shape = $i % 3 === 0 ? 'size-2.5 rounded-full' : ($i % 3 === 1 ? 'h-3.5 w-2 rounded-[2px]' : 'h-2 w-4 rounded-[2px]');
                    @endphp
                    <span class="drc-confetti absolute left-1/2 top-[170px] block {{ $shape }}" style="--bx: {{ (int) round(cos($angle) * $power * 1.6) }}px; --by: {{ (int) round(sin($angle) * $power) }}px; --dx: {{ mt_rand(-120, 120) }}px; --r: {{ mt_rand(-720, 720) }}deg; animation-duration: {{ mt_rand(2600, 3600) }}ms; animation-delay: {{ mt_rand(0, 250) }}ms; background: {{ $color }}"></span>
                @endforeach
            </div>
            <span class="drc-check-pop flex size-[72px] items-center justify-center rounded-full bg-gulf text-ink">
                <svg viewBox="0 0 24 24" class="size-9" fill="none" aria-hidden="true" focusable="false"><path class="drc-check-draw" d="M5 12.5l4.5 4.5L19 7.5" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" pathLength="1"/></svg>
            </span>
            <h1 id="done-title" class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[48px]">See you on the Emerald Coast</h1>
            <div class="flex flex-wrap items-center justify-center gap-2.5">
                <p class="text-body-m font-medium text-ink-secondary">Booking <span class="text-ink">{{ $reservation->number }}</span></p>
                <span class="flex items-center gap-1.5 rounded-full bg-success-bg px-3 py-1 text-caption font-medium text-success"><x-site-check class="size-3.5" aria-hidden="true" />Confirmed</span>
                <span class="flex items-center gap-1.5 rounded-full bg-info-bg px-3 py-1 text-caption font-medium text-info"><x-site-info class="size-3.5" aria-hidden="true" />License check pending</span>
                @if ($agreement?->isSigned())
                    <span class="flex items-center gap-1.5 rounded-full bg-success-bg px-3 py-1 text-caption font-medium text-success"><x-site-check class="size-3.5" aria-hidden="true" />Agreement signed</span>
                @endif
            </div>
            <p class="max-w-[560px] text-body-m text-ink-secondary">Keep your booking number. With the email you booked with ({{ $reservation->customer?->email }}), it opens your booking any time.</p>
            <div class="mt-2 flex flex-wrap items-center justify-center gap-3">
                <x-site::button :href="route('booking.manage', ['number' => $reservation->number])">Manage booking</x-site::button>
                <a href="{{ $calendarUrl }}" class="drc-press inline-flex h-12 items-center rounded-full border-[1.5px] border-border-strong px-6 text-button-m font-semibold text-ink hover:bg-subtle">Add to calendar (.ics)</a>
            </div>
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="{{ $card }}" aria-labelledby="done-trip">
                <h2 id="done-trip" class="text-h4 font-semibold text-ink">Your trip</h2>
                <ul class="flex flex-col gap-3.5">
                    <li class="flex items-center gap-3"><span class="{{ $icon }}"><x-site-car class="size-4" aria-hidden="true" /></span><div><p class="text-body-s font-medium text-ink">{{ $class->displayName() }}</p><p class="text-caption text-ink-secondary">{{ $class->category->singular() }}</p></div></li>
                    <li class="flex items-center gap-3"><span class="{{ $icon }}"><x-site-calendar class="size-4" aria-hidden="true" /></span><div><p class="text-body-s font-medium text-ink">{{ LocalTime::format($reservation->pickup_at, 'D, M j · g:i A') }}</p><p class="text-caption text-ink-secondary">Pickup · {{ $where }}</p></div></li>
                    <li class="flex items-center gap-3"><span class="{{ $icon }}"><x-site-calendar class="size-4" aria-hidden="true" /></span><div><p class="text-body-s font-medium text-ink">{{ LocalTime::format($reservation->return_at, 'D, M j · g:i A') }}</p><p class="text-caption text-ink-secondary">Return · {{ $returnWhere }} · {{ $reservation->days }} {{ str('day')->plural($reservation->days) }}</p></div></li>
                    @if ($payment)
                        <li class="flex items-center gap-3"><span class="{{ $icon }}"><x-site-receipt class="size-4" aria-hidden="true" /></span><div><p class="text-body-s font-medium text-ink">{{ Money::format($payment->amount_cents) }} paid</p>@if ($cardLabel)<p class="text-caption text-ink-secondary">{{ $cardLabel }}</p>@endif</div></li>
                    @endif
                </ul>
            </section>

            <section class="{{ $card }}" aria-labelledby="done-bring">
                <h2 id="done-bring" class="text-h4 font-semibold text-ink">What to bring</h2>
                <ul class="flex flex-col gap-3 text-body-m text-ink">
                    @foreach ([
                        'Your driver license (the same one you entered)',
                        $cardLabel ? "The card you paid with ({$cardLabel}), for the deposit hold" : 'The card you paid with, for the deposit hold',
                        'Your booking number, '.$reservation->number,
                        'Every additional driver and their license',
                    ] as $item)
                        <li class="flex items-start gap-3"><span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-gulf text-ink"><x-site-check class="size-3.5" aria-hidden="true" /></span>{{ $item }}</li>
                    @endforeach
                </ul>
            </section>
        </div>

        @if ($agreement && ! $agreement->isSigned())
            <section class="flex flex-col gap-3 rounded-[28px] bg-brand-soft p-6 sm:flex-row sm:items-center sm:justify-between" aria-labelledby="done-agreement">
                <div class="flex gap-3">
                    <x-site-sign class="mt-0.5 size-5 shrink-0 text-gulf-deep" aria-hidden="true" />
                    <div>
                        <h2 id="done-agreement" class="text-label-m font-semibold text-ink">{{ $signsOnline ? 'Sign your rental agreement before pickup' : 'You’ll sign the agreement at pickup' }}</h2>
                        <p class="text-body-s text-ink-secondary">Agreement {{ $agreement->number }}. {{ $signsOnline ? 'It takes about a minute. The agreement is finalized at pickup, when we add mileage and fuel.' : 'We go through it with you on the counter iPad, with the mileage and fuel.' }}</p>
                    </div>
                </div>
                @if ($signsOnline)<x-site::button :href="$agreementUrl" class="shrink-0">Sign now</x-site::button>@endif
            </section>
        @endif

        <section class="{{ $card }}" aria-labelledby="done-pickup">
            <h2 id="done-pickup" class="text-h4 font-semibold text-ink">Pickup instructions</h2>
            <p class="text-body-m text-ink-secondary">
                @if ($airport)
                    Airport pickup is self-service. Once your license is checked and your paperwork is signed online, we email you that you are good to go, with the lot, row and spot and where the keys are.
                @elseif ($office)
                    Come to our office at {{ $business->addressOneLine() }} at your pickup time.
                @else
                    We bring the car to {{ $where }}. We will confirm the exact time and place with you before your trip.
                @endif
                @if ($business->phone()) Running late? Call or text <a href="tel:{{ $business->phoneE164() }}" class="font-medium text-ink underline underline-offset-2">{{ $business->phone() }}</a>.@endif
            </p>
        </section>
    </main>
</div>
</x-site-layout>
