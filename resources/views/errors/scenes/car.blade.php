{{-- The Destin car (same drawing as site/partials/car-drawing), as a group to place inside a scene. --}}
@php($t = $transform ?? '')
<g transform="{{ $t }}">
    <g class="{{ $class ?? '' }}">
        <ellipse cx="100" cy="76" rx="88" ry="5" fill="#0F1A1C" opacity=".15"/>
        <path d="M10 56Q11 42 30 39L62 36Q76 19 100 17L130 17Q151 19 166 36L183 40Q195 43 195 55V60Q195 65 190 65H15Q10 65 10 60Z" fill="{{ $body ?? '#0F1A1C' }}"/>
        <path d="M72 36Q85 24 100 22H112V36Z M118 22H130Q147 24 159 36H118Z" fill="#9EE9DA"/>
        <rect class="{{ $tail ?? '' }}" x="13" y="47" width="10" height="5" rx="2" fill="#FF6B5A"/>
        <ellipse class="{{ $head ?? '' }}" cx="189" cy="48" rx="5" ry="3.5" fill="#FFF3C4"/>
        <g transform="translate(50 64)"><g class="drc-wheel {{ $wheel ?? '' }}"><circle r="14" fill="#0F1A1C"/><circle r="7" fill="#C9DCD8"/><path d="M0-7V7M-7 0H7" stroke="#0F1A1C" stroke-width="2"/></g></g>
        <g transform="translate(156 64)"><g class="drc-wheel {{ $wheel ?? '' }}"><circle r="14" fill="#0F1A1C"/><circle r="7" fill="#C9DCD8"/><path d="M0-7V7M-7 0H7" stroke="#0F1A1C" stroke-width="2"/></g></g>
    </g>
</g>
