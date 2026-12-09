{{-- Figma filter chip: dark when selected, white with border otherwise. --}}
@props(['active' => false])
<button type="button" aria-pressed="{{ $active ? 'true' : 'false' }}"
    {{ $attributes->class([
        'drc-chip rounded-full px-3.5 py-2 text-label-s font-medium whitespace-nowrap',
        'bg-gulf-800 text-white' => $active,
        'border border-border bg-surface text-ink hover:bg-subtle' => ! $active,
    ]) }}>{{ $slot }}</button>
