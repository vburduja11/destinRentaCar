{{--
  /contact (SEO phase 2, local SEO): name, address and phone exactly as in Business details (the same as the
  footer, the structured data and llms.txt), office hours and a map. The Google map loads only when asked
  (no Google request before), with a plain link to Google Maps beside it.
--}}
@php
    $card = 'rounded-[28px] border border-border bg-surface p-5 shadow-sm lg:p-7';
@endphp
<x-site::page title="Contact">
    <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Contact</p>
    <h1 class="mt-3 text-[40px] font-semibold leading-[44px] tracking-[-0.03em] text-ink lg:text-[56px] lg:leading-[60px]"><x-site::seo-h1>Talk to us</x-site::seo-h1></h1>

    <x-site::quick-answer page="contact" :facts="false" class="!mt-6" />

    <div class="mt-8 grid gap-4 lg:grid-cols-2">
        <section data-nap class="{{ $card }}" aria-labelledby="nap-title" itemscope itemtype="https://schema.org/AutoRental">
            <h2 id="nap-title" class="text-h4 font-semibold text-ink">Where are you?</h2>
            <p class="mt-3 text-body-m font-semibold text-ink" itemprop="name">{{ $business->name() }}</p>
            <address class="mt-1 not-italic text-body-m text-ink-secondary" itemprop="address">{{ $business->addressOneLine() }}</address>
            @if ($business->phone())
                <p class="mt-4"><a href="tel:{{ $business->phoneE164() }}" class="text-body-l font-semibold text-ink underline underline-offset-4" itemprop="telephone">{{ $business->phone() }}</a> <span class="text-body-s text-ink-secondary">call or text</span></p>
            @endif
            @if ($business->email())
                <p class="mt-1"><a href="mailto:{{ $business->email() }}" class="text-body-m text-ink underline underline-offset-4">{{ $business->email() }}</a></p>
            @endif
            <div class="mt-5 flex flex-wrap gap-3">
                <x-site::button :href="route('book')">Book a car</x-site::button>
                <a href="{{ $mapLink }}" target="_blank" rel="noopener" class="drc-press inline-flex h-12 items-center rounded-full border-[1.5px] border-border-strong bg-surface px-5 text-button-m font-semibold text-ink">Open in Google Maps<span class="sr-only"> (opens a new tab)</span></a>
            </div>
        </section>

        <section class="{{ $card }}" aria-labelledby="hours-title">
            <h2 id="hours-title" class="text-h4 font-semibold text-ink">When is the office open?</h2>
            @if ($hours !== [])
                <table class="mt-3 w-full text-body-m">
                    <caption class="sr-only">Office hours</caption>
                    <tbody>
                        @foreach ($hours as [$day, $time])
                            <tr class="border-b border-border last:border-0"><th scope="row" class="py-2 text-left font-medium text-ink">{{ $day }}</th><td class="py-2 text-right text-ink-secondary">{{ $time }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p class="mt-3 text-body-m text-ink-secondary">Call or text us for today's hours.</p>
            @endif
        </section>
    </div>

    <section class="mt-4 overflow-hidden rounded-[28px] border border-border bg-surface shadow-sm" aria-labelledby="map-title" x-data="{ show: false }">
        <h2 id="map-title" class="sr-only">How do I find the office?</h2>
        <div class="relative aspect-[16/10] w-full bg-brand-soft lg:aspect-[16/7]">
            <template x-if="show">
                <iframe src="{{ $mapEmbed }}" title="Map: {{ $business->name() }}, {{ $business->addressOneLine() }}" class="absolute inset-0 size-full border-0" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
            </template>
            <div x-show="!show" class="absolute inset-0 flex flex-col items-center justify-center gap-3 p-6 text-center">
                <x-site-map-pin class="size-8 text-gulf-deep" aria-hidden="true" />
                <p class="max-w-[420px] text-body-m text-ink-secondary">{{ $business->addressOneLine() }}</p>
                <button type="button" @click="show = true" class="drc-press inline-flex h-12 items-center rounded-full bg-ink px-6 text-button-m font-semibold text-white">Show the map</button>
                <p class="text-caption text-ink-muted">The map is from Google.</p>
            </div>
        </div>
    </section>
</x-site::page>
