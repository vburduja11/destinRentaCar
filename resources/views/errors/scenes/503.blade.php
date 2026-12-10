{{-- 503 · Pit stop: the car rides the lift, the gear turns, the "Back soon" sign sways. --}}
<svg viewBox="0 0 560 360" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" class="h-auto w-full">
    <rect y="284" width="560" height="76" fill="#DDE8E6"/>
    <rect x="96" y="96" width="16" height="190" rx="4" fill="#C7D6D3"/><rect x="430" y="96" width="16" height="190" rx="4" fill="#C7D6D3"/>
    <g class="drc-err-sway"><path d="M190 96L232 70M352 96L310 70" stroke="#55666A" stroke-width="2"/><rect x="190" y="96" width="162" height="40" rx="10" fill="#0F1A1C"/><text x="271" y="122" text-anchor="middle" font-family="Geist, sans-serif" font-size="16" font-weight="600" fill="#00D1A8">BACK SOON</text></g>
    <g class="drc-err-lift">
        <rect x="104" y="252" width="334" height="12" rx="4" fill="#55666A"/>
        @include('errors.scenes.car', ['transform' => 'translate(142 160) scale(1.25)'])
    </g>
    <g transform="translate(500 60)"><g class="drc-err-gear"><circle r="18" fill="none" stroke="#00A88A" stroke-width="8" stroke-dasharray="7 5"/><circle r="7" fill="#00A88A"/></g></g>
    <g transform="translate(486 236)"><path d="M10 48L22 0H30L42 48Z" fill="#FF8A3D"/><path d="M15 30H37" stroke="#FFFFFF" stroke-width="6"/><rect y="46" width="52" height="6" rx="2" fill="#FF8A3D"/></g>
</svg>
