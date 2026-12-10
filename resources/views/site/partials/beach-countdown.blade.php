{{-- Beach-time countdown (D7 signature moment, Manage My Booking): the sun rises over moving Gulf waves next to
     "N days to beach time". 1.6 s rise, waves 6 s loop; reduced motion: sun up, waves still. --}}
@props(['pickup'])
@php
    $days = (int) \App\Support\LocalTime::now()->startOfDay()->diffInDays(\App\Support\LocalTime::fromUtc($pickup)->startOfDay(), false);
    $line = match (true) { $days <= 0 => 'Today is beach time', $days === 1 => 'Tomorrow is beach time', default => $days.' days to beach time' };
@endphp
<section data-moment="beach-countdown" {{ $attributes->class('drc-step-in relative flex items-center gap-4 overflow-hidden rounded-[28px] bg-gulf-800 px-5 py-4 text-white lg:px-6') }} aria-label="{{ $line }}">
    <svg viewBox="0 0 96 56" class="h-14 w-24 shrink-0" aria-hidden="true" focusable="false">
        <circle class="drc-beach-sun" cx="48" cy="34" r="14" fill="#F2B33D"/>
        <g class="drc-beach-wave-b"><path d="M0 40Q8 34 16 40T32 40T48 40T64 40T80 40T96 40T112 40T128 40T144 40T160 40T176 40T192 40V56H0Z" fill="#00A88A"/></g>
        <g class="drc-beach-wave-a"><path d="M0 44Q8 38 16 44T32 44T48 44T64 44T80 44T96 44T112 44T128 44T144 44T160 44T176 44T192 44V56H0Z" fill="#00D1A8"/></g>
    </svg>
    <div class="flex flex-col">
        <p class="text-h4 font-semibold">{{ $line }}</p>
        <p class="text-body-s text-on-deep-soft">Pickup {{ \App\Support\LocalTime::format($pickup, 'D, M j · g:i A') }}</p>
    </div>
</section>
