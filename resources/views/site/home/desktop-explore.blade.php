{{-- 03 Explore the Emerald Coast, desktop (Figma 276:389). Photo with pulsing hotspot + callout. --}}
<section class="mx-auto max-w-[1440px] px-20 py-16" aria-labelledby="explore-title">
    <div class="flex items-center gap-16">
        <div class="relative h-[520px] w-[700px] shrink-0 overflow-hidden rounded-[40px]" x-reveal>
            <img src="{{ asset('images/site/hero-mustang.webp') }}" srcset="{{ asset('images/site/hero-mustang-768.webp') }} 768w, {{ asset('images/site/hero-mustang.webp') }} 1536w" sizes="(min-width: 1024px) 50vw, 100vw" width="1536" height="864" decoding="async" alt="A white Mustang parked by the Gulf, with emerald water and white sand" loading="lazy" class="absolute left-0 top-[-6.67%] h-[133.33%] w-[181.82%] max-w-none object-cover">
            <span class="absolute left-[507px] top-[137px] size-9" aria-hidden="true">
                <span class="drc-callout-halo absolute inset-0 rounded-full bg-gulf/50"></span>
                <x-site-hotspot class="relative size-9" />
            </span>
            <p class="absolute left-[300px] top-[90px] rounded-full bg-surface py-2 pl-3 pr-3.5 text-label-s font-medium text-ink shadow-md">Gulf water, minutes from the office</p>
        </div>
        <div class="flex min-w-0 flex-1 flex-col items-start gap-6">
            <x-site::section-title id="explore-title" eyebrow="Explore" lead="Sugar-white sand. Water " accent="this green" tail="." />
            <p class="text-body-l text-ink-secondary" x-reveal>
                From Destin and Miramar Beach to Seaside, Grayton and Watercolor on 30A, the Emerald Coast is made for road days. Pick the car that fits your crew and your gear, and we take care of the rest.
            </p>
            <ul class="flex flex-wrap gap-2" x-reveal>
                @foreach (['Destin', '30A', 'Seaside', 'Miramar Beach', 'Grayton', 'Watercolor'] as $town)
                    <li class="flex items-center gap-1.5 rounded-full bg-brand-soft py-2 pl-2.5 pr-3.5 text-label-s font-medium text-ink"><x-site-map-pin class="size-4 text-gulf-deep" aria-hidden="true" />{{ $town }}</li>
                @endforeach
            </ul>
            <x-site::button :href="route('book')" x-reveal>Browse available cars</x-site::button>
        </div>
    </div>
</section>
