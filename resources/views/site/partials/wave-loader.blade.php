{{-- Wave loader (D7 signature moment): two Gulf waves roll in place of a spinner, with a plain-words status.
     $status false when it sits inside a button that already says aria-busy. Reduced motion: still waves. --}}
@props(['label' => 'Working…', 'status' => true, 'light' => true])
<span data-moment="wave-loader" @if ($status) role="status" @endif {{ $attributes->class('inline-flex items-center gap-2.5') }}>
    <svg viewBox="0 0 48 16" class="h-4 w-12 shrink-0 overflow-hidden" aria-hidden="true" focusable="false">
        <g class="drc-wave-b"><path d="M0 10Q6 5 12 10T24 10T36 10T48 10T60 10T72 10T84 10T96 10" fill="none" stroke="{{ $light ? '#9EE9DA' : '#00A88A' }}" stroke-width="2.5" stroke-linecap="round"/></g>
        <g class="drc-wave-a"><path d="M0 8Q6 3 12 8T24 8T36 8T48 8T60 8T72 8T84 8T96 8" fill="none" stroke="{{ $light ? '#FFFFFF' : '#007A66' }}" stroke-width="2.5" stroke-linecap="round"/></g>
    </svg>
    <span>{{ $label }}</span>
</span>
