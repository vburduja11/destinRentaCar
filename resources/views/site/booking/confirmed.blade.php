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
    $labels = ['Trip', 'Vehicle', 'Extras', 'Drivers', 'Review', 'Payment', 'Agreement', 'Done'];
    $card = 'flex flex-col gap-4 rounded-[28px] bg-surface p-6 shadow-sm';
    $icon = 'flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-soft text-gulf-deep';
@endphp
<x-site-layout :title="'Booking '.$reservation->number.' confirmed · '.$business->name()">
<div class="min-h-dvh bg-bg">
    <header class="border-b border-border bg-surface">
        <div class="mx-auto flex h-[68px] max-w-[1440px] items-center gap-6 px-4 lg:px-[60px]">
            <a href="{{ route('home') }}" aria-label="{{ $business->name() }} home"><x-site::logo size="sm" /></a>
            <ol class="hidden flex-1 items-center justify-center gap-2 lg:flex" aria-label="Booking steps">
                @foreach ($labels as $i => $name)
                    @php $n = $i + 1; $later = $name === 'Agreement'; @endphp
                    @if ($n > 1)<li aria-hidden="true" class="h-px w-5 {{ $later ? 'bg-border' : 'bg-gulf' }}"></li>@endif
                    <li class="flex items-center gap-1.5 text-label-s font-medium {{ $n === 8 ? 'text-ink' : 'text-ink-secondary' }}" @if ($n === 8) aria-current="step" @endif>
                        @if ($n === 8)
                            <span class="flex size-6 items-center justify-center rounded-full bg-ink text-caption text-white">8</span>
                        @elseif ($later)
                            <span class="flex size-6 items-center justify-center rounded-full bg-subtle text-caption">7</span>
                        @else
                            <span class="flex size-6 items-center justify-center rounded-full bg-gulf text-ink"><x-site-check class="size-3.5" aria-hidden="true" /></span>
                        @endif
                        <span>{{ $name }}</span>@if ($later)<span class="sr-only">: signed before pickup</span>@endif
                    </li>
                @endforeach
            </ol>
            @if ($business->phone())
                <a href="tel:{{ $business->phoneE164() }}" class="drc-press ml-auto flex h-9 items-center gap-2 rounded-full bg-subtle px-3.5 text-label-s font-medium text-ink"><x-site-phone class="size-4" aria-hidden="true" /><span class="max-sm:sr-only">{{ $business->phone() }}</span></a>
            @endif
        </div>
    </header>

    <main id="main" class="mx-auto flex w-full max-w-[1040px] flex-col gap-6 px-4 pb-20 pt-6 lg:pt-10">
        <section class="drc-step-in flex flex-col items-center gap-4 rounded-[28px] bg-surface px-6 py-10 text-center shadow-md" aria-labelledby="done-title">
            <span class="drc-check-pop flex size-[72px] items-center justify-center rounded-full bg-gulf text-ink"><x-site-check class="size-9" aria-hidden="true" /></span>
            <h1 id="done-title" class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[48px]">See you on the Emerald Coast</h1>
            <div class="flex flex-wrap items-center justify-center gap-2.5">
                <p class="text-body-m font-medium text-ink-secondary">Booking <span class="text-ink">{{ $reservation->number }}</span></p>
                <span class="flex items-center gap-1.5 rounded-full bg-success-bg px-3 py-1 text-caption font-medium text-success"><x-site-check class="size-3.5" aria-hidden="true" />Confirmed</span>
                <span class="flex items-center gap-1.5 rounded-full bg-info-bg px-3 py-1 text-caption font-medium text-info"><x-site-info class="size-3.5" aria-hidden="true" />License check pending</span>
            </div>
            <p class="max-w-[560px] text-body-m text-ink-secondary">Keep your booking number. With the email you booked with ({{ $reservation->customer?->email }}), it opens your booking any time.</p>
            <div class="mt-2 flex flex-wrap items-center justify-center gap-3">
                <x-site::button :href="route('booking.manage')">Manage booking</x-site::button>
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
