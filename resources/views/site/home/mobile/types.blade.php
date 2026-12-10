{{-- Browse by type (Figma 289:1249): swipe rail, one tile per type the fleet has. --}}
<section class="flex flex-col gap-3 pt-7" aria-labelledby="m-types-title">
    @include('site.home.mobile.section-header', ['title' => 'Browse by type', 'id' => 'm-types-title', 'link' => 'All cars', 'href' => route('book')])
    <ul class="flex snap-x snap-mandatory scroll-px-5 gap-2.5 overflow-x-auto px-5 pb-1 [scrollbar-width:none]" tabindex="0">
        @foreach ($categories as $i => $category)
            @php $sample = $classes->first(fn ($c) => $c->category === $category && $c->imageUrl()); @endphp
            <li class="shrink-0 snap-start" x-reveal style="--i: {{ min($i, 3) }}">
                <a href="{{ route('book', ['type' => $category->value]) }}" class="drc-press flex w-28 flex-col gap-1.5 rounded-[18px] bg-surface px-2 pb-2.5 pt-2 shadow-sm">
                    <span class="flex h-[60px] w-24 items-center justify-center overflow-hidden rounded-xl bg-subtle">
                        @if ($sample)
                            <img src="{{ $sample->imageUrl() }}" alt="" loading="lazy" decoding="async" width="695" height="443" class="size-full object-cover">
                        @else
                            <x-site-delivery class="size-7 text-gulf-deep" aria-hidden="true" />
                        @endif
                    </span>
                    <span class="text-center text-label-s font-medium text-ink">{{ $category->label() }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</section>
