{{-- "Held for you · 14:32". Turns amber and pulses in the last minute (Figma 312:1254); at zero the page rechecks. --}}
@if ($hold)
    <p wire:key="timer-{{ $hold->token }}" x-data="holdTimer(@js($hold->expires_at->toIso8601String()))" :class="warn ? 'bg-warning-bg text-warning animate-pulse motion-reduce:animate-none' : 'bg-brand-soft text-gulf-deep'"
        class="flex h-9 items-center gap-1.5 whitespace-nowrap rounded-full px-3 text-label-s font-medium" role="timer" :aria-label="'Car held for you for ' + label">
        <x-site-clock class="size-4" aria-hidden="true" />
        @unless ($short ?? false)<span>Held for you ·</span>@else<span class="sr-only">Held for you</span>@endunless
        <span x-text="label" class="tabular-nums">{{ now()->diff($hold->expires_at)->format('%I:%S') }}</span>
    </p>
@endif
