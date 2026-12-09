{{-- Why choose us, mobile (Figma 290:663): 2 × 2 cards. --}}
<section class="flex flex-col gap-3 pt-7" aria-labelledby="m-why-title">
    @include('site.home.mobile.section-header', ['title' => 'Local, simple, upfront', 'id' => 'm-why-title'])
    <ul class="grid grid-cols-2 gap-2.5 px-4">
        @foreach ([['receipt', 'Prices before you pay', 'Rental, extras, delivery, fees and tax, line by line.'], ['delivery', 'Delivery to where you stay', 'VPS, ECP, DTS airports or a spot you choose.'], ['map-pin', 'A local team', 'Locally owned for over 10 years.'], ['grid', 'Manage it online', 'Change dates, add a driver or extras.']] as $i => [$icon, $title, $text])
            <li class="flex flex-col gap-2.5 rounded-3xl bg-surface p-3.5 shadow-sm" x-reveal style="--i: {{ $i }}">
                <span class="flex size-9 items-center justify-center rounded-full bg-brand-soft"><x-dynamic-component :component="'site-'.$icon" class="size-[18px] text-gulf-deep" aria-hidden="true" /></span>
                <h3 class="text-label-m font-medium text-ink">{{ $title }}</h3>
                <p class="text-caption font-medium text-ink-secondary">{{ $text }}</p>
            </li>
        @endforeach
    </ul>
</section>
