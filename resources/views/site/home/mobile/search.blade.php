{{-- Mobile search card (Figma 287:578). Place row opens the pickup & return sheet (293:2737). --}}
@php
    $initial = [
        'pickup' => $search['pickup']->format('Y-m-d\TH:i'),
        'return' => $search['return']->format('Y-m-d\TH:i'),
        'place' => $places[0]['code'] ?? 'office',
        'places' => $places,
    ];
@endphp
<div class="drc-hero-item px-4 pb-2 pt-3" style="--i:1">
    <form method="GET" action="{{ route('book') }}" data-track-submit="search" x-data="searchForm(@js($initial))" @place-chosen.window="choose($event.detail.code, $event.detail.which)" @place-elsewhere.window="elsewhere = $event.detail" class="flex flex-col gap-3 rounded-[28px] bg-surface p-4 shadow-md" aria-label="Find a car">
        <button type="button" @click="$dispatch('open-sheet', { name: 'place', which: 'place', current: place })" class="flex items-center gap-3 rounded-2xl bg-subtle px-3 py-2.5 text-left transition-colors duration-quick ease-standard active:bg-border" aria-haspopup="dialog">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-surface"><x-site-map-pin class="size-[18px] text-gulf-deep" aria-hidden="true" /></span>
            <span class="flex min-w-0 flex-1 flex-col gap-0.5 font-medium">
                <span class="text-caption text-ink-secondary" x-text="elsewhere ? 'Pickup' : 'Pickup & return'">Pickup &amp; return</span>
                <span class="truncate text-label-m text-ink" x-text="placeTitle(place)">{{ ($places[0]['title'] ?? '').(($places[0]['free'] ?? false) ? ' · Free' : '') }}</span>
            </span>
            <x-site-chevron-right class="size-[18px] shrink-0 text-ink-secondary" aria-hidden="true" />
        </button>
        <button type="button" x-show="elsewhere" x-cloak @click="$dispatch('open-sheet', { name: 'place', which: 'returnPlace', current: returnPlace })" class="flex items-center gap-3 rounded-2xl bg-subtle px-3 py-2.5 text-left" aria-haspopup="dialog">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-surface"><x-site-map-pin class="size-[18px] text-gulf-deep" aria-hidden="true" /></span>
            <span class="flex min-w-0 flex-1 flex-col gap-0.5 font-medium"><span class="text-caption text-ink-secondary">Return</span><span class="truncate text-label-m text-ink" x-text="placeTitle(returnPlace)"></span></span>
            <x-site-chevron-right class="size-[18px] shrink-0 text-ink-secondary" aria-hidden="true" />
        </button>
        <button type="button" @click="elsewhere = ! elsewhere" :aria-pressed="elsewhere" class="flex w-fit items-center gap-1.5 rounded-md pl-1 text-label-s font-medium text-gulf-deep">
            <x-site-plus class="size-4 transition-transform duration-quick ease-standard" ::class="elsewhere && 'rotate-45'" aria-hidden="true" />
            <span x-text="elsewhere ? 'Return to the same place' : 'Return somewhere else'">Return somewhere else</span>
        </button>
        <input type="hidden" name="pickup_place" :value="place" value="{{ $initial['place'] }}">
        <input type="hidden" name="return_place" :value="elsewhere ? returnPlace : place" value="{{ $initial['place'] }}">
        <div class="flex gap-2">
            @foreach (['pickup' => ['Pickup', 'pickup', 'mPickupInput'], 'return' => ['Return', 'ret', 'mReturnInput']] as $name => [$text, $model, $ref])
                <label class="relative flex min-w-0 flex-1 cursor-pointer flex-col gap-1 rounded-2xl bg-subtle px-3 py-2.5">
                    <span class="flex items-center gap-1.5 text-caption font-medium text-ink-secondary"><x-site-calendar class="size-3.5 text-gulf-deep" aria-hidden="true" />{{ $text }}</span>
                    <span class="truncate text-label-m font-medium text-ink" x-text="label({{ $model }}, true)" aria-hidden="true">{{ $search[$name]->format('D, M j · g A') }}</span>
                    <input x-ref="{{ $ref }}" x-model="{{ $model }}" type="datetime-local" name="{{ $name }}" value="{{ $initial[$name] }}" step="1800" aria-label="{{ $text }} date and time" class="absolute inset-0 size-full cursor-pointer opacity-0">
                </label>
            @endforeach
        </div>
        <x-site::button type="submit" class="w-full">Find a car</x-site::button>
    </form>
</div>
