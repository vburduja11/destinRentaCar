{{-- 06 Why choose us, desktop (Figma 276:522). Cards fade up 80 ms apart. --}}
<section id="why" class="mx-auto max-w-[1440px] px-20 pb-28 pt-24" aria-labelledby="why-title">
    <x-site::section-title id="why-title" eyebrow="Why Destin Rent A Car" lead="Local, simple, " accent="upfront." />
    <ul class="mt-10 grid grid-cols-4 gap-5">
        @foreach ($benefits as $i => [$icon, $title, $text])
            <li class="flex flex-col gap-3.5 rounded-3xl bg-surface px-6 py-7 shadow-sm" x-reveal style="--i: {{ $i }}">
                <span class="flex size-12 items-center justify-center rounded-[14px] bg-brand-soft"><x-dynamic-component :component="'site-'.$icon" class="size-[22px] text-gulf-deep" aria-hidden="true" /></span>
                <h3 class="text-h4 font-semibold text-ink">{{ $title }}</h3>
                <p class="text-body-s text-ink-secondary">{{ $text }}</p>
            </li>
        @endforeach
    </ul>
</section>
