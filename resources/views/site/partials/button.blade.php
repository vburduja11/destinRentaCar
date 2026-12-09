{{--
  Pill button (Figma 225:275). 48 px on web, 52 px "lg". Variants: ink (primary), gulf, outline-dark, white.
  Hover darkens 180 ms, press scales to 0.98 in 100 ms, focus ring instant (D7).
--}}
@props(['href' => null, 'variant' => 'ink', 'size' => 'md', 'icon' => 'arrow-right', 'type' => 'button'])
@php
    $classes = \Illuminate\Support\Arr::toCssClasses([
        'drc-press group inline-flex shrink-0 items-center justify-center gap-2.5 whitespace-nowrap rounded-full font-semibold focus-visible:outline-3 focus-visible:outline-offset-2',
        'h-12 px-6 text-button-m' => $size === 'md',
        'h-[52px] px-7 text-button-l' => $size === 'lg',
        'bg-ink text-white hover:bg-gulf-800' => $variant === 'ink',
        'bg-gulf text-ink hover:bg-seaglass' => $variant === 'gulf',
        'border-[1.5px] border-white/40 text-white hover:bg-white/10' => $variant === 'outline-dark',
        'bg-white text-ink hover:bg-brand-soft' => $variant === 'white',
    ]);
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
        @if ($icon)<x-dynamic-component :component="'site-'.$icon" class="size-5 transition-transform duration-quick ease-standard group-hover:translate-x-0.5" aria-hidden="true" />@endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
        @if ($icon)<x-dynamic-component :component="'site-'.$icon" class="size-5 transition-transform duration-quick ease-standard group-hover:translate-x-0.5" aria-hidden="true" />@endif
    </button>
@endif
