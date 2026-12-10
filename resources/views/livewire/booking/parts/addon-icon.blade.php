{{--
  Extra icons. Complete at rest; when chosen they play once (D7 signature, motion.css "Beach gear"):
  the closed umbrella opens (and stays open), the chair back unfolds, the cooler lid lifts with ice, the child seat rocks.
--}}
<svg viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" {{ $attributes ?? '' }} class="drc-gear {{ $class ?? 'size-7' }}" aria-hidden="true">
    @switch($icon)
        @case('umbrella')
            {{-- Closed (folded along the pole) until chosen; then it opens and stays open. --}}
            <path class="drc-umb-closed" d="M14 5.5 11.8 15.5c1.4.8 3 .8 4.4 0Z" />
            <g class="drc-umbrella">
                <path class="drc-canopy" d="M4 14a10 10 0 0 1 20 0c-1.67-1.2-3.33-1.2-5 0-1.67-1.2-3.33-1.2-5 0-1.67-1.2-3.33-1.2-5 0-1.67-1.2-3.33-1.2-5 0Z" />
            </g>
            <path d="M14 4v1.5M14 15v8" />
            <path d="M8 24h12" opacity=".5" />
            @break
        @case('beach-chair')
            <path class="drc-chair-back" d="M9.5 20.5 14.5 7.5" />
            <path d="M6 16.5h12.5l3 4.5M9 16.5 6.5 21M15 16.5l-1.5 4.5" />
            <path d="M5 23.5h18" opacity=".5" />
            @break
        @case('cooler')
            <rect x="5" y="12" width="18" height="11" rx="2" />
            <g class="drc-lid"><path d="M4.5 12h19v-1.5a1.5 1.5 0 0 0-1.5-1.5H6a1.5 1.5 0 0 0-1.5 1.5Z" /><path d="M12 9V7.5h4V9" /></g>
            <rect class="drc-ice" x="10" y="11" width="3" height="3" rx=".6" />
            <rect class="drc-ice drc-ice-2" x="15" y="11" width="3" height="3" rx=".6" />
            <path d="M11 17.5h6" />
            @break
        @case('child-seat')
            <g class="drc-seat">
                <path d="M10 5h4a2 2 0 0 1 2 2v7h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H10a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z" />
                <path d="M11 14h5" opacity=".6" />
            </g>
            <path d="M8.5 21v2.5M19.5 21v2.5" />
            <path class="drc-spark" d="M23 4v3M21.5 5.5h3" />
            @break
        @default
            <rect x="6" y="9" width="16" height="12" rx="2" /><path d="M11 9V7a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2M6 14h16" />
    @endswitch
</svg>
