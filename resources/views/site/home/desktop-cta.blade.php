{{-- 09 Final CTA, desktop (Figma 277:550). Slow Gulf glow breathes behind it (6 s loop, off with reduced motion). --}}
<section class="mx-auto max-w-[1440px] px-20 pb-28" aria-labelledby="cta-title">
    <div class="relative h-[360px] overflow-hidden rounded-[40px] bg-gulf-800" x-reveal>
        <div class="drc-glow pointer-events-none absolute left-[760px] top-[-220px] size-[700px] rounded-full bg-[radial-gradient(closest-side,#00d1a873,#00d1a800)]" aria-hidden="true"></div>
        <div class="absolute left-[72px] top-[72px] flex flex-col items-start gap-6">
            <h2 id="cta-title" class="w-[720px] text-[64px] font-semibold leading-[64px] tracking-[-0.04em] text-white">Your <span class="text-gulf">Emerald Coast</span> ride is waiting.</h2>
            <div class="flex gap-3">
                <x-site::button :href="route('book')" variant="gulf" size="lg">Browse available vehicles</x-site::button>
                @if ($business->phone())
                    <a href="tel:{{ $business->phoneE164() }}" class="drc-press flex h-[52px] items-center gap-2 rounded-full border-[1.5px] border-white/40 pl-6 pr-7 text-button-l font-semibold text-white hover:bg-white/10">
                        <x-site-phone class="size-5 text-gulf" aria-hidden="true" />Call or Text<span class="sr-only"> {{ $business->phone() }}</span>
                    </a>
                @endif
            </div>
        </div>
    </div>
</section>
