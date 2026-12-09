{{-- Pickup & return (Figma 289:1460): grouped list; rows open the booking with that place chosen. --}}
<section id="m-delivery" class="flex flex-col gap-3 pt-7" aria-labelledby="m-places-title">
    @include('site.home.mobile.section-header', ['title' => 'Pickup & return', 'id' => 'm-places-title', 'link' => 'Delivery', 'href' => route('delivery')])
    <p class="px-5 text-body-s text-ink-secondary">Free at our office, or contactless airport delivery.</p>
    <div class="flex flex-col gap-2.5 px-4">
        <ul class="flex flex-col overflow-hidden rounded-3xl bg-surface shadow-sm" x-reveal>
            @foreach ($places as $p)
                <li class="border-b border-border last:border-b-0">
                    <a href="{{ route('book', ['pickup_place' => $p['code'], 'return_place' => $p['code']]) }}" class="flex items-center gap-3 p-3.5 transition-colors duration-quick ease-standard active:bg-subtle">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-soft"><x-dynamic-component :component="'site-'.$p['icon']" class="size-5 text-gulf-deep" aria-hidden="true" /></span>
                        <span class="flex min-w-0 flex-1 flex-col gap-0.5 font-medium"><span class="text-label-m text-ink">{{ $p['title'] }}</span><span class="truncate text-caption text-ink-secondary">{{ $p['subtitle'] }}</span></span>
                        @if ($p['free'])
                            <span class="rounded-full bg-gulf px-2.5 py-1 text-label-s font-medium text-ink">Free</span>
                        @else
                            <x-site-chevron-right class="size-[18px] text-ink-secondary" aria-hidden="true" />
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
        @if ($business->phone())
            <a href="tel:{{ $business->phoneE164() }}" class="flex items-center gap-2.5 rounded-2xl bg-brand-soft px-3.5 py-3 text-body-s text-ink"><x-site-info class="size-[18px] text-gulf-deep" aria-hidden="true" />Another spot? Call or text us.</a>
        @endif
    </div>
</section>
