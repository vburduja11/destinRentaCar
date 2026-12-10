{{-- Search bar, desktop (Figma 274:1317) + "Return somewhere else" switch (274:1342). GET to /book. --}}
@php
    $initial = [
        'pickup' => $search['pickup']->format('Y-m-d\TH:i'),
        'return' => $search['return']->format('Y-m-d\TH:i'),
        'place' => $places[0]['code'] ?? 'office',
        'places' => $places,
    ];
@endphp
<form method="GET" action="{{ route('book') }}" data-track-submit="search" x-data="searchForm(@js($initial))" class="relative" aria-label="Find a car">
    <div class="flex h-[92px] items-center rounded-full bg-surface p-2.5 shadow-[0_24px_56px_-12px_#0b2a2e29,0_2px_6px_0_#0b2a2e0f]">
        {{-- Pickup --}}
        <div class="relative flex min-w-0 flex-1">
            <button type="button" @click="open('pickupInput')" class="flex w-full min-w-0 items-center gap-3 rounded-full py-2 pl-[22px] pr-4 text-left transition-colors duration-quick ease-standard hover:bg-subtle">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#e9f7f3]"><x-site-calendar class="size-5 text-gulf-deep" aria-hidden="true" /></span>
                <span class="flex min-w-0 flex-col gap-0.5 font-medium whitespace-nowrap">
                    <span class="text-caption text-ink-muted">Pickup</span>
                    <span class="truncate text-label-m text-ink" x-text="label(pickup)">{{ $search['pickup']->format('D, M j · g:i A') }}</span>
                </span>
            </button>
            <input x-ref="pickupInput" x-model="pickup" type="datetime-local" name="pickup" value="{{ $initial['pickup'] }}" step="1800" tabindex="-1" aria-hidden="true" class="pointer-events-none absolute bottom-0 left-6 h-px w-48 opacity-0">
        </div>
        <span class="h-10 w-px shrink-0 bg-[#e3ecea]" aria-hidden="true"></span>
        {{-- Return --}}
        <div class="relative flex min-w-0 flex-1">
            <button type="button" @click="open('returnInput')" class="flex w-full min-w-0 items-center gap-3 rounded-full py-2 pl-[22px] pr-4 text-left transition-colors duration-quick ease-standard hover:bg-subtle">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#e9f7f3]"><x-site-calendar class="size-5 text-gulf-deep" aria-hidden="true" /></span>
                <span class="flex min-w-0 flex-col gap-0.5 font-medium whitespace-nowrap">
                    <span class="text-caption text-ink-muted">Return</span>
                    <span class="truncate text-label-m text-ink" x-text="label(ret)">{{ $search['return']->format('D, M j · g:i A') }}</span>
                </span>
            </button>
            <input x-ref="returnInput" x-model="ret" type="datetime-local" name="return" value="{{ $initial['return'] }}" step="1800" tabindex="-1" aria-hidden="true" class="pointer-events-none absolute bottom-0 left-6 h-px w-48 opacity-0">
        </div>
        <span class="h-10 w-px shrink-0 bg-[#e3ecea]" aria-hidden="true"></span>
        {{-- Pickup & return place --}}
        <div class="relative flex min-w-0 flex-1" @click.outside="placeOpen = false" @keydown.escape="placeOpen = false">
            <button type="button" @click="placeOpen = ! placeOpen" :aria-expanded="placeOpen" aria-haspopup="listbox" class="flex w-full min-w-0 items-center gap-3 rounded-full py-2 pl-[22px] pr-4 text-left transition-colors duration-quick ease-standard hover:bg-subtle">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#e9f7f3]"><x-site-map-pin class="size-5 text-gulf-deep" aria-hidden="true" /></span>
                <span class="flex min-w-0 flex-col gap-0.5 font-medium whitespace-nowrap">
                    <span class="text-caption text-ink-muted" x-text="elsewhere ? 'Pickup' : 'Pickup & return'">Pickup &amp; return</span>
                    <span class="truncate text-label-m text-ink" x-text="placeLabel(place)">{{ $places[0]['label'] ?? '' }}</span>
                </span>
            </button>
            <input type="hidden" name="pickup_place" :value="place" value="{{ $initial['place'] }}">
            <input type="hidden" name="return_place" :value="elsewhere ? returnPlace : place" value="{{ $initial['place'] }}">
            <ul x-cloak x-show="placeOpen" x-transition:enter="drc-launch-enter" x-transition:enter-start="drc-launch-from" x-transition:enter-end="drc-launch-to" role="listbox" aria-label="Pickup place" class="absolute bottom-[calc(100%+16px)] left-0 z-30 w-[340px] origin-bottom-left rounded-3xl bg-surface p-2 shadow-md">
                @foreach ($places as $p)
                    <li role="option" :aria-selected="place === '{{ $p['code'] }}'" tabindex="0" @click="choose('{{ $p['code'] }}')" @keydown.enter.prevent="choose('{{ $p['code'] }}')" @keydown.space.prevent="choose('{{ $p['code'] }}')" class="flex cursor-pointer items-center gap-3 rounded-2xl p-2.5 transition-colors duration-quick ease-standard hover:bg-subtle focus-visible:bg-subtle" :class="place === '{{ $p['code'] }}' && 'bg-brand-soft'">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-soft"><x-dynamic-component :component="'site-'.$p['icon']" class="size-5 text-gulf-deep" aria-hidden="true" /></span>
                        <span class="flex min-w-0 flex-1 flex-col"><span class="text-label-m font-medium text-ink">{{ $p['title'] }}</span><span class="truncate text-caption font-medium text-ink-muted">{{ $p['subtitle'] }}</span></span>
                        @if ($p['free'])<span class="rounded-full bg-gulf px-2.5 py-1 text-label-s font-medium text-ink">Free</span>@endif
                    </li>
                @endforeach
            </ul>
        </div>
        {{-- Find a car --}}
        <button type="submit" class="drc-press group flex h-[72px] shrink-0 items-center justify-center gap-2.5 rounded-full bg-ink pl-[30px] pr-[26px] text-button-l font-semibold text-white hover:bg-gulf-800 focus-visible:outline-3 focus-visible:outline-offset-2">
            Find a car
            <span class="flex size-8 items-center justify-center rounded-full bg-gulf transition-transform duration-quick ease-standard group-hover:translate-x-0.5"><x-site-arrow-right class="size-[18px] text-ink" aria-hidden="true" /></span>
        </button>
    </div>

    {{-- Return somewhere else (switch) + return place when on --}}
    <div class="mt-3.5 flex items-center gap-4 pl-[30px]">
        <label class="flex cursor-pointer items-center gap-2 text-label-s font-medium text-ink">
            <input type="checkbox" x-model="elsewhere" class="peer sr-only" role="switch">
            <span class="relative h-5 w-9 rounded-full bg-[#cfddda] transition-colors duration-quick ease-standard peer-checked:bg-gulf-deep peer-focus-visible:outline-3 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-gulf-deep after:absolute after:left-0.5 after:top-0.5 after:size-4 after:rounded-full after:bg-white after:shadow-sm after:transition-transform after:duration-quick peer-checked:after:translate-x-4" aria-hidden="true"></span>
            Return somewhere else
        </label>
        <div x-cloak x-show="elsewhere" x-transition.opacity class="relative" @click.outside="returnPlaceOpen = false" @keydown.escape="returnPlaceOpen = false">
            <button type="button" @click="returnPlaceOpen = ! returnPlaceOpen" :aria-expanded="returnPlaceOpen" aria-haspopup="listbox" class="flex items-center gap-1.5 rounded-full border border-border bg-surface px-3.5 py-1.5 text-label-s font-medium text-ink hover:border-gulf">
                Return to <span class="text-gulf-deep" x-text="placeLabel(returnPlace)"></span><x-site-chevron-right class="size-4 rotate-90" aria-hidden="true" />
            </button>
            <ul x-show="returnPlaceOpen" x-transition:enter="drc-launch-enter" x-transition:enter-start="drc-launch-from" x-transition:enter-end="drc-launch-to" role="listbox" aria-label="Return place" class="absolute left-0 top-[calc(100%+8px)] z-30 w-[300px] origin-top-left rounded-3xl bg-surface p-2 shadow-md">
                @foreach ($places as $p)
                    <li role="option" :aria-selected="returnPlace === '{{ $p['code'] }}'" tabindex="0" @click="choose('{{ $p['code'] }}', 'returnPlace')" @keydown.enter.prevent="choose('{{ $p['code'] }}', 'returnPlace')" class="flex cursor-pointer items-center gap-3 rounded-2xl p-2.5 hover:bg-subtle focus-visible:bg-subtle" :class="returnPlace === '{{ $p['code'] }}' && 'bg-brand-soft'">
                        <x-dynamic-component :component="'site-'.$p['icon']" class="size-5 text-gulf-deep" aria-hidden="true" />
                        <span class="text-label-m font-medium text-ink">{{ $p['title'] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</form>
