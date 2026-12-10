{{-- 500 · Engine trouble: hood up, steam rises, warning triangle blinks; the wrench calms it. --}}
<svg viewBox="0 0 560 360" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" class="h-auto w-full">
    <circle cx="90" cy="80" r="26" fill="#F2B33D" opacity=".9"/>
    <rect y="262" width="560" height="98" fill="#2B3A3D"/>
    <path d="M0 310H560" stroke="#FFFFFF" stroke-width="4" stroke-dasharray="26 22" opacity=".7"/>
    @include('errors.scenes.car', ['transform' => 'translate(130 164) scale(1.25)'])
    <path class="drc-err-hood" d="M308 210L352 168L362 176L322 214Z" fill="#23363A"/>
    <g class="drc-err-steam" fill="#FFFFFF">
        <circle cx="356" cy="196" r="10"/><circle style="animation-delay:.4s" cx="368" cy="190" r="8"/><circle style="animation-delay:.8s" cx="346" cy="188" r="7"/>
    </g>
    <g class="drc-err-blink"><path d="M474 300L500 252L526 300Z" fill="#F2B33D"/><path d="M500 268V284M500 290V293" stroke="#0F1A1C" stroke-width="4" stroke-linecap="round"/></g>
    <g transform="translate(70 286) rotate(-30)"><g class="drc-err-wrench"><path d="M0 0H44" stroke="#C7D6D3" stroke-width="8" stroke-linecap="round"/><path d="M44-10A12 12 0 1 1 44 10L40 0Z" fill="#C7D6D3"/></g></g>
</svg>
