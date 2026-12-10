{{-- 403 · Road closed: the barrier lamps flash in turn; the car has stopped short. --}}
<svg viewBox="0 0 560 360" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" class="h-auto w-full">
    <rect y="262" width="560" height="98" fill="#2B3A3D"/>
    <path d="M0 312H560" stroke="#FFFFFF" stroke-width="4" stroke-dasharray="26 22" opacity=".7"/>
    @include('errors.scenes.car', ['transform' => 'translate(20 172) scale(1.25)', 'class' => 'drc-err-stop', 'tail' => 'drc-err-brake'])
    <rect x="334" y="196" width="10" height="80" fill="#55666A"/><rect x="514" y="196" width="10" height="80" fill="#55666A"/>
    <rect x="316" y="206" width="226" height="28" rx="6" fill="#FFFFFF"/>
    <g fill="#D93A2B"><path d="M330 206h22l-16 28h-22z"/><path d="M374 206h22l-16 28h-22z"/><path d="M418 206h22l-16 28h-22z"/><path d="M462 206h22l-16 28h-22z"/><path d="M506 206h22l-16 28h-22z"/></g>
    <circle class="drc-err-lamp-a" cx="339" cy="186" r="10" fill="#F2B33D"/><circle class="drc-err-lamp-b" cx="519" cy="186" r="10" fill="#F2B33D"/>
    <g><rect x="364" y="92" width="130" height="58" rx="10" fill="#FFFFFF" stroke="#D93A2B" stroke-width="5"/><text x="429" y="118" text-anchor="middle" font-family="Geist, sans-serif" font-size="15" font-weight="700" fill="#D93A2B">ROAD</text><text x="429" y="138" text-anchor="middle" font-family="Geist, sans-serif" font-size="15" font-weight="700" fill="#D93A2B">CLOSED</text></g>
    <rect x="425" y="150" width="8" height="56" fill="#55666A"/>
    <g class="drc-err-honk" stroke="#F2B33D" stroke-width="3" stroke-linecap="round"><path d="M276 214l14-8M278 228h16M276 242l14 8"/></g>
</svg>
