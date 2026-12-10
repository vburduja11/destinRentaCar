{{-- Explore the coast, mobile (Figma 290:700): photo card with copy over a dark fade, town chips rail. --}}
<section class="flex flex-col gap-3 pt-7" aria-labelledby="m-explore-title">
    @include('site.home.mobile.section-header', ['title' => 'Explore the coast', 'id' => 'm-explore-title'])
    <div class="px-4" x-reveal>
        <div class="relative h-[324px] overflow-hidden rounded-[28px]">
            <img src="{{ asset('images/site/hero-mustang.webp') }}" srcset="{{ asset('images/site/hero-mustang-768.webp') }} 768w, {{ asset('images/site/hero-mustang.webp') }} 1536w" sizes="100vw" width="1536" height="864" decoding="async" alt="A white Mustang parked by the Gulf" loading="lazy" class="absolute inset-0 size-full object-cover object-[60%_50%]">
            <div class="absolute inset-0 bg-gradient-to-b from-ink/10 via-ink/55 via-35% to-ink/95" aria-hidden="true"></div>
            <div class="absolute inset-x-0 bottom-0 flex flex-col gap-2 p-5">
                <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf">Explore</p>
                <p class="text-h3 font-semibold text-white">Sugar-white sand. Water this green.</p>
                <p class="text-body-s text-white/85">From Destin and Miramar Beach to Seaside, Grayton and Watercolor on 30A, the coast is made for road days.</p>
            </div>
        </div>
    </div>
    <ul class="flex gap-2 overflow-x-auto px-5 pb-1 [scrollbar-width:none]" tabindex="0">
        @foreach (['Destin', '30A', 'Seaside', 'Miramar Beach', 'Grayton', 'Watercolor'] as $town)
            <li class="flex shrink-0 items-center gap-1.5 rounded-full border border-border bg-surface px-3 py-2 text-label-s font-medium text-ink"><x-site-wave class="size-4 text-gulf-deep" aria-hidden="true" />{{ $town }}</li>
        @endforeach
    </ul>
</section>
