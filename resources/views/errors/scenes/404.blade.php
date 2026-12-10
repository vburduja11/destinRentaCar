{{-- 404 · Stuck in the sand: car rocks with wheels spinning, sand puffs; a push frees it. --}}
<svg viewBox="0 0 560 360" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" class="h-auto w-full">
    <circle class="drc-err-sun" cx="468" cy="78" r="30" fill="#F2B33D"/>
    <g class="drc-err-cloud" fill="#FFFFFF"><ellipse cx="120" cy="70" rx="34" ry="12"/><ellipse cx="144" cy="62" rx="22" ry="12"/></g>
    <g class="drc-err-sea"><path d="M0 192Q35 182 70 192T140 192T210 192T280 192T350 192T420 192T490 192T560 192T630 192T700 192T770 192T840 192T910 192T980 192T1050 192T1120 192V240H0Z" fill="#9EE9DA" opacity=".75"/></g>
    <path d="M0 230Q140 210 280 224T560 218V360H0Z" fill="#F4E4C1"/>
    <g class="drc-err-sign">
        <rect x="452" y="150" width="8" height="116" rx="3" fill="#8A5A2B"/>
        <path d="M410 156H492L506 170L492 184H410Z" fill="#FFFFFF" stroke="#C7D6D3"/>
        <text x="420" y="175" font-family="Geist, sans-serif" font-size="14" font-weight="600" fill="#007A66">HOME</text>
        <path d="M444 192H526V220H444L430 206Z" fill="#FFFFFF" stroke="#C7D6D3"/>
        <text x="452" y="211" font-family="Geist, sans-serif" font-size="14" font-weight="600" fill="#007A66">BOOK</text>
    </g>
    <g class="drc-err-car">@include('errors.scenes.car', ['transform' => 'translate(118 166) scale(1.25)', 'class' => 'drc-err-stuck', 'wheel' => 'drc-err-spin'])</g>
    <g class="drc-err-mound" fill="#E9D3A6"><ellipse cx="180" cy="262" rx="40" ry="17"/><ellipse cx="313" cy="262" rx="40" ry="17"/></g>
    <circle class="drc-err-puff" cx="150" cy="250" r="10" fill="#F4E4C1"/>
    <circle class="drc-err-puff" style="animation-delay:.3s" cx="282" cy="252" r="8" fill="#E9D3A6"/>
    <circle class="drc-err-puff" style="animation-delay:.5s" cx="160" cy="246" r="6" fill="#E9D3A6"/>
    <g fill="#F2B33D" opacity=".8"><path d="M60 300l6 10h-12z"/><circle cx="508" cy="310" r="5"/></g>
</svg>
