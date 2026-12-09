{{-- Total odometer: digits roll to the new total in 600 ms tide-out (D7 booking). --}}
<p class="{{ $size }} font-semibold tracking-[-0.02em] text-ink" x-data="odometer(@js($cents))" x-on:total-changed.window="cents = $event.detail.cents">
    <span class="sr-only">{{ \App\Support\Money::format($cents) }}</span>
    <span class="drc-odo" aria-hidden="true" x-cloak>$<template x-for="(d, i) in digits" :key="i"><span :class="d.isDigit && 'drc-odo-digit'"><template x-if="d.isDigit"><span :style="`transform: translateY(-${d.offset}lh)`"><template x-for="n in 10"><b x-text="n - 1"></b></template></span></template><template x-if="! d.isDigit"><span x-text="d.ch"></span></template></span></template></span>
</p>
