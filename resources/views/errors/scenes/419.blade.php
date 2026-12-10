{{-- 419 · Meter expired: needle swings into the red and the EXPIRED flag pops; a coin resets it. --}}
<svg viewBox="0 0 560 360" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" class="h-auto w-full">
    <rect y="270" width="560" height="90" fill="#2B3A3D"/>
    <rect y="262" width="560" height="10" fill="#C7D6D3"/>
    @include('errors.scenes.car', ['transform' => 'translate(40 166) scale(1.25)'])
    <rect x="404" y="196" width="12" height="70" fill="#55666A"/>
    <rect x="372" y="104" width="76" height="96" rx="22" fill="#0F2A2C"/>
    <circle cx="410" cy="144" r="24" fill="#FFFFFF"/>
    <path d="M390 150A21 21 0 0 1 400 125" stroke="#00D1A8" stroke-width="6" fill="none"/>
    <path d="M420 125A21 21 0 0 1 430 150" stroke="#D93A2B" stroke-width="6" fill="none"/>
    <g transform="translate(410 148)"><g class="drc-err-needle"><path d="M0 0L-2 -18L0 -21L2 -18Z" fill="#0F1A1C" stroke="#0F1A1C" stroke-width="2"/></g><circle r="3" fill="#0F1A1C"/></g>
    <rect x="398" y="180" width="24" height="4" rx="2" fill="#5FDCC0"/>
    <g class="drc-err-flag"><rect x="440" y="96" width="96" height="30" rx="6" fill="#D93A2B"/><text x="488" y="116" text-anchor="middle" font-family="Geist, sans-serif" font-size="14" font-weight="700" fill="#FFFFFF">EXPIRED</text></g>
    <circle class="drc-err-coin" cx="410" cy="60" r="10" fill="#F2B33D" stroke="#8A4B00" stroke-width="2"/>
</svg>
