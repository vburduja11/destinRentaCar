{{-- Figma StatusBadge (234:265): pill with tone colour and icon. Tones: success, warning, error, info, neutral, accent, brand. --}}
@props(['tone' => 'neutral', 'label'])
@php
    $icon = match ($tone) {
        'success' => 'drc-check',
        'warning' => 'drc-clock-warning',
        'error' => 'drc-alert',
        'accent' => 'drc-sun',
        'brand' => 'drc-car',
        default => 'drc-clock',
    };
    $classes = match ($tone) {
        'success' => 'bg-success-bg text-success',
        'warning' => 'bg-warning-bg text-warning',
        'error' => 'bg-error-bg text-error',
        'info' => 'bg-info-bg text-info',
        'accent', 'brand' => 'bg-brand-soft text-gulf-deep',
        default => 'bg-subtle text-ink-secondary',
    };
@endphp
<span {{ $attributes->class("inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full py-[5px] ps-2.5 pe-3 text-label-s font-medium {$classes}") }}>
    <x-filament::icon :icon="$icon" class="size-4 shrink-0" />
    {{ $label }}
</span>
