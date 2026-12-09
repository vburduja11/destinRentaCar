{{-- Closing call to action: the homepage CTA on desktop (Figma 277:550), a compact deep card on mobile. --}}
<div class="hidden lg:block">@include('site.home.desktop-cta')</div>
<section class="px-5 pb-28 lg:hidden" aria-labelledby="m-cta-title">
    <div class="relative flex flex-col gap-4 overflow-hidden rounded-[28px] bg-gulf-800 p-6" x-reveal>
        <div class="drc-glow pointer-events-none absolute -right-24 -top-24 size-72 rounded-full bg-[radial-gradient(closest-side,#00d1a873,#00d1a800)]" aria-hidden="true"></div>
        <h2 id="m-cta-title" class="relative text-[34px] font-semibold leading-[38px] tracking-[-0.03em] text-white">Your <span class="text-gulf">Emerald Coast</span> ride is waiting.</h2>
        <x-site::button :href="route('book')" variant="gulf" class="relative w-full">Browse available vehicles</x-site::button>
        @if ($business->phone())
            <a href="tel:{{ $business->phoneE164() }}" class="drc-press relative flex h-12 items-center justify-center gap-2 rounded-full border-[1.5px] border-white/40 text-button-m font-semibold text-white">
                <x-site-phone class="size-5 text-gulf" aria-hidden="true" />Call or Text {{ $business->phone() }}
            </a>
        @endif
    </div>
</section>
