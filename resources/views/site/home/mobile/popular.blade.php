{{-- Popular on the coast (Figma 289:1272): swipe rail of compact vehicle cards. --}}
<section class="flex flex-col gap-3 pt-7" aria-labelledby="m-popular-title">
    @include('site.home.mobile.section-header', ['title' => 'Popular on the coast', 'id' => 'm-popular-title', 'link' => 'See all', 'href' => route('book')])
    <ul class="flex snap-x snap-mandatory scroll-px-5 gap-2.5 overflow-x-auto px-5 pb-1 [scrollbar-width:none]" tabindex="0">
        @foreach ($classes->sortBy(fn ($c) => $heroClass && $c->is($heroClass) ? 0 : 1)->values() as $i => $class)
            <li class="w-[236px] shrink-0 snap-start" x-reveal style="--i: {{ min($i, 3) }}">
                <article class="drc-car-card group/card relative flex h-full flex-col gap-2 rounded-[22px] border border-transparent bg-surface p-3 shadow-sm">
                    <div class="relative h-[118px] w-full overflow-hidden rounded-[14px] bg-subtle">
                        @if ($class->imageUrl())<img src="{{ $class->imageUrl() }}" alt="" loading="lazy" decoding="async" width="695" height="443" class="drc-car-photo size-full object-cover">@endif
                        @if (config('drc.approval_labels'))<span class="absolute left-2 top-2 rounded-full bg-surface px-2 py-[3px] text-caption font-medium text-ink-secondary">Photo rights to confirm</span>@endif
                    </div>
                    <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">{{ $class->category->singular() }}</p>
                    <div class="flex items-center gap-2">
                        @if ($class->makeLogoUrl())<img src="{{ $class->makeLogoUrl() }}" alt="" loading="lazy" decoding="async" width="54" height="15" class="h-[15px] w-auto max-w-[54px] shrink-0">@endif
                        <h3 class="min-w-0 flex-1 text-label-m font-medium text-ink">{{ $class->displayName() }}</h3>
                    </div>
                    <ul class="flex gap-3 text-caption font-medium text-ink-secondary">
                        @if ($class->seats)<li class="flex items-center gap-1"><x-site-seats class="size-3.5" aria-hidden="true" />{{ $class->seats }} seats</li>@endif
                        @if ($class->fuel_type)<li class="flex items-center gap-1"><x-site-fuel class="size-3.5" aria-hidden="true" />{{ $class->fuel_type }}</li>@endif
                    </ul>
                    <div class="mt-auto flex items-center gap-2 pt-2">
                        <div class="flex min-w-0 flex-1 flex-col whitespace-nowrap">
                            @if ($class->daily_rate_cents !== null)
                                <p class="flex items-end gap-1"><span class="text-price-m font-semibold text-ink">{{ \App\Support\Money::format($class->daily_rate_cents, true) }}</span><span class="text-caption font-medium text-ink-secondary">/ day</span></p>
                                <p class="text-caption font-medium text-ink-muted">Daily rate</p>
                            @else
                                <p class="text-label-s font-medium text-ink-secondary">Call for a rate</p>
                            @endif
                        </div>
                        <a href="{{ route('book', ['class' => $class->slug]) }}" class="drc-press flex size-10 shrink-0 items-center justify-center rounded-full bg-ink text-white after:absolute after:inset-0 after:content-['']" aria-label="Check dates for the {{ $class->displayName() }}"><x-site-arrow-right class="size-[18px]" aria-hidden="true" /></a>
                    </div>
                </article>
            </li>
        @endforeach
    </ul>
</section>
