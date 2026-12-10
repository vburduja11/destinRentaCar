{{-- Mobile hero (Figma 287:558): photo fades into the page, glass app-bar buttons, price callout. --}}
<section class="relative" aria-labelledby="m-hero-title">
    <div class="relative -mb-14 h-[330px] overflow-hidden">
        <div class="drc-hero-car absolute inset-0" aria-hidden="true">
            <x-site::photo path="images/site/hero-mustang.webp" small="images/site/hero-mustang-768.webp" small-width="768" sizes="100vw" width="1536" height="864" alt="" fetchpriority="high" class="drc-hero-photo absolute inset-0 size-full object-cover" />
        </div>
        <div class="absolute inset-0 bg-gradient-to-b from-bg/0 via-bg/0 via-60% to-bg" aria-hidden="true"></div>
        <div class="absolute inset-x-0 top-0 h-[130px] bg-gradient-to-b from-bg/95 to-bg/0" aria-hidden="true"></div>
        @if ($heroClass)
            <a href="{{ route('book', ['class' => $heroClass->slug]) }}" class="absolute left-[170px] top-[109px] block">
                <span class="drc-callout-dot absolute left-[77px] top-0 size-3.5 rounded-full border-[3px] border-white bg-gulf shadow-md" aria-hidden="true"></span>
                <span class="drc-callout-line absolute left-[83px] top-3.5 h-[27px] w-px bg-ink" aria-hidden="true"></span>
                <span class="drc-callout mt-[41px] flex flex-col gap-0.5 whitespace-nowrap rounded-xl bg-surface px-3 py-2 font-medium shadow-md">
                    <span class="text-label-s text-ink">{{ $heroClass->displayName() }}</span>
                    <span class="flex items-baseline gap-1"><span class="text-label-m text-gulf-deep">from {{ \App\Support\Money::format($heroClass->daily_rate_cents, true) }}</span><span class="text-caption text-ink-secondary">/ day</span></span>
                </span>
            </a>
        @endif
        <header class="drc-hero-nav absolute inset-x-0 top-0 flex items-center gap-2 pb-2 pl-5 pr-4 pt-[max(12px,env(safe-area-inset-top))]">
            <x-site::logo size="sm" />
            <span class="flex-1"></span>
            @if ($business->phone())
                <a href="tel:{{ $business->phoneE164() }}" class="drc-press flex size-11 items-center justify-center rounded-full border border-white/90 bg-white/70 text-ink backdrop-blur-sm" aria-label="Call or text {{ $business->phone() }}"><x-site-phone class="size-5" aria-hidden="true" /></a>
            @endif
            <button type="button" @click="$dispatch('open-sheet', 'menu')" class="drc-press flex size-11 items-center justify-center rounded-full border border-white/90 bg-white/70 text-ink backdrop-blur-sm" aria-label="Open menu" aria-haspopup="dialog"><x-site-menu class="size-5" aria-hidden="true" /></button>
        </header>
    </div>
    <div class="relative flex flex-col items-start gap-2.5 px-5 pb-1">
        <p class="drc-hero-item flex items-center gap-1.5 rounded-full bg-brand-soft py-1.5 pl-2 pr-2.5 text-label-s font-medium text-gulf-deep" style="--i:0"><x-site-map-pin class="size-3.5" aria-hidden="true" />Destin · 30A · Miramar Beach</p>
        <p id="m-hero-title" role="heading" aria-level="1" class="drc-hero-item text-[44px] font-semibold leading-[46px] tracking-[-0.03em] text-ink" style="--i:0">Drive the Emerald Coast.</p>
        <p class="drc-hero-item text-body-m text-ink-secondary" style="--i:0">Free pickup at our Miramar Beach office, or contactless delivery to VPS, ECP or DTS airport.</p>
    </div>
</section>
