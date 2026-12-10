{{-- 429 · Traffic jam: brake lights blink, the light is red; it turns green when the wait is over. --}}
<svg viewBox="0 0 560 360" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" class="h-auto w-full">
    <rect y="250" width="560" height="110" fill="#2B3A3D"/>
    <path d="M0 316H560" stroke="#FFFFFF" stroke-width="4" stroke-dasharray="26 22" opacity=".7"/>
    <g class="drc-err-jam">
        @include('errors.scenes.car', ['transform' => 'translate(-60 196) scale(.95)', 'tail' => 'drc-err-brake', 'body' => '#00A88A'])
        @include('errors.scenes.car', ['transform' => 'translate(132 196) scale(.95)', 'tail' => 'drc-err-brake'])
        @include('errors.scenes.car', ['transform' => 'translate(324 196) scale(.95)', 'tail' => 'drc-err-brake', 'body' => '#0F2A2C'])
    </g>
    <rect x="520" y="70" width="10" height="190" fill="#55666A"/>
    <rect x="502" y="40" width="46" height="112" rx="12" fill="#0F1A1C"/>
    <circle class="drc-err-red" cx="525" cy="64" r="11" fill="#D93A2B"/>
    <circle cx="525" cy="96" r="11" fill="#3A4A4D"/>
    <circle class="drc-err-green" cx="525" cy="128" r="11" fill="#3A4A4D"/>
    <g class="drc-err-honk" stroke="#F2B33D" stroke-width="3" stroke-linecap="round"><path d="M500 200l14-8M502 214h16M500 228l14 8"/></g>
</svg>
