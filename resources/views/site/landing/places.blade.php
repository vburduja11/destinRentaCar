{{-- /locations: every place page as a photo card (owner, Dec 10: simple, no fees, nothing internal). --}}
@php
    $business = app(\App\Domain\Settings\BusinessIdentity::class);
    $codes = $airports->map(fn ($l) => strtoupper($l->code))->join(', ', ' and ');
@endphp
<x-site::page title="Locations" wide>
    <div class="mx-auto max-w-[1440px] px-4 pt-2 lg:px-10 lg:pt-6">
        <nav aria-label="Breadcrumb" class="mb-3 px-1 text-caption text-ink-muted lg:px-10"><a href="{{ route('home') }}" class="hover:text-ink">Home</a> <span aria-hidden="true">/</span> <span aria-current="page">Locations</span></nav>
        <section data-index-hero class="flex max-w-[880px] flex-col px-1 pt-4 lg:px-10 lg:pt-10" aria-labelledby="places-title">
            <p class="inline-flex w-fit items-center gap-2 rounded-full bg-brand-soft px-3.5 py-2 text-label-s font-medium text-gulf-deep lg:text-label-m"><x-site-map-pin class="size-4" aria-hidden="true" />Destin · Miramar Beach · 30A</p>
            <h1 id="places-title" class="mt-4 text-[36px] font-semibold leading-[40px] tracking-[-0.03em] text-ink text-balance lg:mt-5 lg:text-[56px] lg:leading-[60px]">Where we <span class="text-gulf-deep">meet you</span></h1>
            <p class="mt-4 max-w-[640px] text-body-m text-ink-secondary lg:text-body-l">Pick up free at our Miramar Beach office{{ $codes ? ', land at '.$codes.' and one of our team gives you the keys' : '' }}, or have the car brought to your door.</p>
            <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                <x-site::button :href="route('book')" size="lg">Find a car</x-site::button>
                @if ($business->phone())
                    <a href="tel:{{ $business->phoneE164() }}" class="drc-press inline-flex h-[52px] items-center justify-center gap-2 rounded-full border-[1.5px] border-border-strong bg-surface px-6 text-button-m font-semibold text-ink hover:bg-subtle"><x-site-phone class="size-5 text-gulf-deep" aria-hidden="true" />Call or text {{ $business->phone() }}</a>
                @endif
            </div>
        </section>
    </div>

    <div class="mx-auto flex max-w-[1440px] flex-col gap-14 px-5 pb-20 pt-12 lg:gap-20 lg:px-20 lg:pt-16">
        <section aria-label="Places">
            @include('site.landing.partials.place-cards', ['slugs' => $landing->placeSlugs(), 'tall' => true, 'grid' => 'grid gap-3 sm:grid-cols-2 lg:grid-cols-3 lg:gap-5'])
        </section>

        <section class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-start lg:gap-14" aria-labelledby="answer-title" x-reveal>
            <div class="flex flex-col gap-3">
                <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Quick answer</p>
                <h2 id="answer-title" class="text-[28px] font-semibold leading-[34px] tracking-[-0.03em] text-ink lg:text-[36px] lg:leading-[42px]">Where to pick up your rental car</h2>
                <a href="{{ route('delivery') }}" class="mt-2 inline-flex w-fit items-center gap-1.5 text-label-m font-medium text-gulf-deep hover:underline">Delivery &amp; pickup<x-site-arrow-right class="size-4" aria-hidden="true" /></a>
            </div>
            <div class="[&_[data-quick-answer]]:mt-0">
                <x-site::quick-answer>{{ $facts->who() }} Pick up free at our office{{ $codes ? ", or at {$codes} ".\Illuminate\Support\Str::plural('airport', $airports->count()).', where one of our team gives you the keys' : '' }}. We also deliver to hotels, homes and vacation rentals in our area.</x-site::quick-answer>
                <x-site::last-updated :updated="$updated" />
            </div>
        </section>
    </div>

    @include('site.info.cta')
</x-site::page>
