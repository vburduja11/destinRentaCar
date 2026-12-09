{{-- Extra icons. Beach gear "comes alive" when chosen (D7 signature): canopy opens, chair back unfolds, cooler lid lifts with ice. --}}
<svg viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" {{ $attributes ?? '' }} class="{{ $class ?? 'size-7' }}" aria-hidden="true">
    @switch($icon)
        @case('umbrella')
            <path class="drc-canopy" d="M4 13a10 10 0 0 1 20 0Z" />
            <path d="M14 13v9a2 2 0 0 1-4 0" />
            @break
        @case('beach-chair')
            <path class="drc-chair-back" d="M9 21 14 8" />
            <path d="M6 16h13l3 5M9 16l-3 5M15 16l2-3" />
            @break
        @case('cooler')
            <rect x="5" y="12" width="18" height="11" rx="2" />
            <path class="drc-lid" d="M5 12h18v-2a1 1 0 0 0-1-1H6a1 1 0 0 0-1 1Z" />
            <rect class="drc-ice" x="10" y="12" width="3" height="3" rx=".5" />
            <rect class="drc-ice drc-ice-2" x="14" y="12" width="3" height="3" rx=".5" />
            <path d="M11 17h6" />
            @break
        @case('child-seat')
            <path d="M10 5h4a2 2 0 0 1 2 2v7h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H10a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z" />
            <path d="M8 21v2M19 21v2" />
            @break
        @default
            <rect x="6" y="9" width="16" height="12" rx="2" /><path d="M11 9V7a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2M6 14h16" />
    @endswitch
</svg>
