{{-- Eyebrow + Display/L heading with a Gulf accent (every desktop homepage section). --}}
@props(['eyebrow', 'lead' => '', 'accent' => '', 'tail' => '', 'id' => null, 'dark' => false])
<div {{ $attributes->class('flex flex-col gap-3') }} x-reveal>
    <p @class(['text-eyebrow font-semibold uppercase tracking-[0.12em]', 'text-gulf' => $dark, 'text-gulf-deep' => ! $dark])>{{ $eyebrow }}</p>
    <h2 @if ($id) id="{{ $id }}" @endif class="text-[64px] font-semibold leading-[64px] tracking-[-0.04em] text-ink text-balance">{{ $lead }}<span class="text-gulf-deep">{{ $accent }}</span>{{ $tail }}</h2>
</div>
