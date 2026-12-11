{{--
  01 Hero, desktop (Figma 274:1287). Motion (456:925 + signature "Car drives in and parks"):
  photo rolls in from the right and settles 108% → 100% (1000–1400 ms tide-out), headlights flash twice at 1.4 s,
  nav drops in at 100 ms, copy / search / trust rise one after another from 200 ms (120 ms apart),
  then the price callout line draws from the dot and the label rises at 1.5 s.
--}}
<section class="relative overflow-hidden" aria-labelledby="hero-title">
    <div class="relative mx-auto h-[868px] max-w-[1440px] px-20 pt-8">
        {{-- Hero photo (final · beach Mustang) with its three page-colour fades --}}
        <div class="pointer-events-none absolute left-[420px] top-[150px] h-[596px] w-[1060px] overflow-hidden" aria-hidden="true">
            <div class="drc-hero-car absolute inset-0">
                <x-site::photo path="images/site/hero-mustang.webp" small="images/site/hero-mustang-768.webp" small-width="768" sizes="100vw" width="1536" height="864" alt="A white Ford Mustang rental car by the Gulf in Destin, Florida" fetchpriority="high" class="drc-hero-photo absolute inset-0 size-full object-cover" />
                <span class="drc-hero-lamp absolute left-[29%] top-[49%] size-24 -translate-x-1/2 -translate-y-1/2 rounded-full bg-[radial-gradient(closest-side,#fff7c8,#ffe27a99_45%,transparent)] mix-blend-screen"></span>
                <span class="drc-hero-lamp absolute left-[63%] top-[50%] size-28 -translate-x-1/2 -translate-y-1/2 rounded-full bg-[radial-gradient(closest-side,#fff7c8,#ffe27a99_45%,transparent)] mix-blend-screen"></span>
            </div>
            <div class="absolute left-0 top-0 h-full w-[560px] bg-gradient-to-r from-bg via-bg/85 via-35% to-bg/0"></div>
            <div class="absolute left-0 top-0 h-40 w-full bg-gradient-to-b from-bg to-bg/0"></div>
            <div class="absolute bottom-0 left-0 h-[180px] w-full bg-gradient-to-b from-bg/0 to-bg"></div>
        </div>

        <x-site::nav :business="$business" />

        {{-- Copy --}}
        <div class="relative z-10 mt-20 flex w-[560px] flex-col items-start gap-6">
            <p class="drc-hero-item flex items-center gap-2 rounded-full border border-[#e3ecea] bg-surface py-1.5 pl-1.5 pr-3.5" style="--i:0">
                <span class="rounded-full bg-gulf px-2 py-[3px] text-caption font-medium text-ink">FL</span>
                <span class="text-label-s font-medium text-ink">Destin · 30A · Miramar Beach</span>
            </p>
            <h1 id="hero-title" class="drc-hero-item text-[96px] font-semibold leading-[92px] tracking-[-0.045em] text-ink" style="--i:0"><x-site::seo-h1>
                Drive the<br>
                <span class="bg-gradient-to-r from-[#008c74] to-[#006e8c] bg-clip-text text-transparent">Emerald<br>Coast.</span>
            </x-site::seo-h1></h1>
            <p class="drc-hero-item text-body-l text-ink-muted" style="--i:0">
                Beach-ready cars, picked up free at our Miramar Beach office or delivered contactless to VPS, ECP or DTS airport. Book in a few minutes.
            </p>
            <ul class="drc-hero-item flex gap-6 text-label-s font-medium text-ink" style="--i:2">
                <li class="flex items-center gap-2"><x-site-map-pin class="size-[18px] text-gulf-deep" aria-hidden="true" />Free pickup at our office</li>
                <li class="flex items-center gap-2"><x-site-delivery class="size-[18px] text-gulf-deep" aria-hidden="true" />Contactless airport delivery</li>
            </ul>
        </div>

        {{-- Search bar (274:1317) --}}
        <div class="drc-hero-item absolute left-20 top-[700px] z-10 w-[1040px] max-w-[calc(100%-10rem)]" style="--i:1">
            @include('site.home.search-desktop')
        </div>

        {{-- Hotspot · Ford Mustang (274:1346): dot pops, line draws up, label rises --}}
        @if ($heroClass)
            <a href="{{ route('book', ['class' => $heroClass->slug]) }}" class="group absolute left-[1040px] top-[200px] z-10 hidden h-[180px] w-[320px] min-[1360px]:block">
                <span class="drc-callout-halo absolute left-[-4px] top-[140px] size-10 rounded-full bg-gulf/40" aria-hidden="true"></span>
                <span class="drc-callout-dot absolute left-2 top-[152px] size-4 rounded-full border-[3px] border-white bg-ink shadow-md" aria-hidden="true"></span>
                <svg class="drc-callout-line absolute left-[15px] top-0.5 h-[150px] w-[100px]" viewBox="0 0 100 150" fill="none" aria-hidden="true"><path d="M1 150V30C1 23.3 4.3 20 11 20H100" stroke="#0F1A1C" stroke-width="1.25"/></svg>
                <span class="drc-callout absolute left-[124px] top-0 flex flex-col gap-0.5 whitespace-nowrap">
                    <span class="text-label-m font-medium text-ink group-hover:underline">{{ $heroClass->displayName() }}</span>
                    <span class="flex items-baseline gap-1.5"><span class="text-price-m font-semibold text-ink">from {{ \App\Support\Money::format($heroClass->daily_rate_cents, true) }}</span><span class="text-body-s text-ink-muted">/ day</span></span>
                    <span class="text-caption font-medium text-ink-muted">Daily rate</span>
                </span>
            </a>
        @endif
    </div>
</section>
