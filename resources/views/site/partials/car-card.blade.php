{{--
  Vehicle class card (Figma 234:476). Hover or focus: lift 4 px, lift shadow, Gulf border, photo 104%
  (250 ms standard), plus the "wheels turn" signature as a small car badge. Name is "{Make Model} or Similar".
--}}
@props(['car'])
@php /** @var \App\Models\VehicleClass $car */ @endphp
<article {{ $attributes->class('drc-car-card group/card relative flex flex-col overflow-hidden rounded-3xl border border-border bg-surface shadow-sm') }}>
    <div class="relative h-[196px] w-full overflow-hidden bg-[#eff8f6]">
        @if ($car->photoPath())
            <x-site::photo :path="$car->photoPath()" :alt="$car->photoAlt()" width="695" height="443" loading="lazy" class="drc-car-photo absolute inset-0 size-full object-cover" />
        @elseif ($car->imageUrl())
            <img src="{{ $car->imageUrl() }}" alt="{{ $car->photoAlt() }}" loading="lazy" decoding="async" width="695" height="443" class="drc-car-photo absolute inset-0 size-full object-cover">
        @endif
        @if (config('drc.approval_labels'))
            <span class="absolute left-3 top-3 rounded-full bg-surface/90 px-2.5 py-1 text-caption font-medium text-ink-secondary">Photo rights to confirm</span>
        @endif
    </div>
    <div class="flex flex-col gap-3 px-5 pb-5 pt-[18px]">
        <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">{{ $car->category->singular() }}</p>
        <div class="flex items-center gap-2">
            @if ($car->makeLogoUrl())
                <img src="{{ $car->makeLogoUrl() }}" alt="" loading="lazy" decoding="async" width="68" height="19" class="h-[19px] w-auto max-w-[68px] shrink-0 object-contain">
            @endif
            <h3 class="min-w-0 flex-1 truncate text-h4 font-semibold text-ink" title="{{ $car->displayName() }}">{{ $car->displayName() }}</h3>
        </div>
        <ul class="flex gap-4 text-body-s text-ink-secondary">
            @if ($car->seats)
                <li class="flex items-center gap-1.5"><x-site-seats class="size-[18px]" aria-hidden="true" />{{ $car->seats }} seats</li>
            @endif
            @if ($car->fuel_type)
                <li class="flex items-center gap-1.5"><x-site-fuel class="size-[18px]" aria-hidden="true" />{{ $car->fuel_type }}</li>
            @endif
            @if ($car->doors)
                <li class="flex items-center gap-1.5"><x-site-transmission class="size-[18px]" aria-hidden="true" />{{ $car->doors }} doors</li>
            @endif
        </ul>
        <div class="h-px w-full bg-border"></div>
        <div class="flex items-center gap-2">
            <div class="flex min-w-0 flex-1 flex-col whitespace-nowrap">
                @if ($car->daily_rate_cents !== null)
                    <p class="flex items-baseline gap-1"><span class="text-price-m font-semibold text-ink">{{ \App\Support\Money::format($car->daily_rate_cents, true) }}</span><span class="text-body-s text-ink-secondary">/ day</span></p>
                    <p class="text-caption font-medium text-ink-muted">Daily rate</p>
                @else
                    <p class="text-label-m font-medium text-ink-secondary">Call for a rate</p>
                @endif
            </div>
            <x-site::button :href="route('book', ['class' => $car->slug])" class="relative after:absolute after:inset-0 after:content-['']" aria-label="Check dates for the {{ $car->displayName() }}">Check dates</x-site::button>
        </div>
    </div>
    {{-- Wheels turn on hover (signature moment, Figma 469:858). --}}
    <span class="pointer-events-none absolute right-3 top-[152px] flex items-center rounded-full bg-surface/90 px-2 py-1 opacity-0 shadow-sm transition-opacity duration-base ease-standard group-hover/card:opacity-100 group-focus-within/card:opacity-100">
        <x-site::car-drawing class="h-5 w-[52px]" />
    </span>
</article>
