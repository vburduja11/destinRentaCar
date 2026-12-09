{{-- 04 Delivery & pickup options, desktop (Figma 338:2292). Places come from rule 15 and Settings › Places. --}}
@php $others = array_values(array_filter($places, fn ($p) => ! $p['free'])); @endphp
<section id="delivery" class="bg-surface" aria-labelledby="delivery-title">
    <div class="mx-auto flex max-w-[1440px] flex-col gap-10 px-20 py-24">
        <div class="flex flex-col gap-3">
            <x-site::section-title id="delivery-title" eyebrow="Pickup & return" lead="Pick up here, or " accent="we come to you." />
            <p class="w-[640px] text-body-l text-ink-secondary" x-reveal>Free pickup at our Miramar Beach office, or contactless delivery to three airports and a spot you choose. Pickup and return places can differ.</p>
        </div>
        <div class="flex items-stretch gap-6">
            @if ($office)
                <div class="flex w-[440px] shrink-0 flex-col gap-5 rounded-[32px] bg-gulf-800 p-8" x-reveal style="--i:0">
                    <div class="flex items-center justify-between">
                        <span class="flex size-14 items-center justify-center rounded-full bg-gulf"><x-site-home class="size-[26px] text-ink" aria-hidden="true" /></span>
                        @if ($office->deliveryFeeCents() === 0)<span class="rounded-full bg-gulf px-3.5 py-1.5 text-label-m font-medium text-ink">Free</span>@endif
                    </div>
                    <h3 class="text-h2 font-semibold text-white">{{ $office->siteTitle() }}</h3>
                    <p class="text-body-l text-on-deep-soft">{{ $business->addressOneLine() }}</p>
                    <ul class="flex flex-col gap-2.5 border-t border-white/15 pt-4 text-body-m text-white/90">
                        <li class="flex items-center gap-2.5"><x-site-check class="size-[18px] text-gulf" aria-hidden="true" />Walk in, sign and drive</li>
                        @if ($business->phone())<li class="flex items-center gap-2.5"><x-site-phone class="size-[18px] text-gulf" aria-hidden="true" />Call anytime · <a href="tel:{{ $business->phoneE164() }}" class="underline-offset-4 hover:underline">{{ $business->phone() }}</a></li>@endif
                        <li class="flex items-center gap-2.5"><x-site-map-pin class="size-[18px] text-gulf" aria-hidden="true" />Minutes from Destin and 30A</li>
                    </ul>
                    <div class="flex-1"></div>
                    <a href="{{ $business->directionsUrl() }}" target="_blank" rel="noopener" class="drc-press group flex w-fit items-center gap-1.5 rounded-full bg-white/10 px-[18px] py-3 text-label-m font-medium text-white hover:bg-white/20">
                        Get directions <x-site-arrow-right class="size-4 transition-transform duration-quick ease-standard group-hover:translate-x-0.5" aria-hidden="true" /><span class="sr-only">(opens Google Maps)</span>
                    </a>
                </div>
            @endif
            <div class="flex min-w-0 flex-1 flex-col gap-6">
                <ul class="grid grid-cols-2 gap-6">
                    @foreach ($others as $i => $p)
                        <li class="flex flex-col gap-3.5 rounded-[28px] bg-surface p-7 shadow-sm" x-reveal style="--i: {{ $i + 1 }}">
                            <div class="flex items-center justify-between">
                                <span class="flex size-[52px] items-center justify-center rounded-full bg-brand-soft"><x-dynamic-component :component="'site-'.$p['icon']" class="size-6 text-gulf-deep" aria-hidden="true" /></span>
                                <span class="rounded-full bg-subtle px-2.5 py-[5px] text-label-s font-medium text-ink-secondary">{{ $p['code'] === 'custom' ? 'Call to confirm' : 'Contactless' }}</span>
                            </div>
                            <h3 class="text-h3 font-semibold text-ink">{{ $p['title'] }}</h3>
                            <p class="text-body-m text-ink-secondary">{{ $p['subtitle'] }}</p>
                        </li>
                    @endforeach
                </ul>
                @if ($business->phone())
                    <p class="flex items-center gap-2.5 rounded-[18px] bg-brand-soft px-[18px] py-3.5 text-body-m text-ink" x-reveal>
                        <x-site-phone class="size-[18px] text-gulf-deep" aria-hidden="true" />
                        <span>Need another spot? Call or text <a href="tel:{{ $business->phoneE164() }}" class="font-medium underline-offset-4 hover:underline">{{ $business->phone() }}</a> for a quote.</span>
                    </p>
                @endif
            </div>
        </div>
    </div>
</section>
