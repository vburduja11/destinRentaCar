{{-- One topic on a landing page: h2 and body copy. --}}
@props(['title', 'id'])
<section class="mt-12 flex flex-col gap-4 lg:mt-16" aria-labelledby="{{ $id }}">
    <h2 id="{{ $id }}" class="text-[26px] font-semibold leading-[32px] tracking-[-0.02em] text-ink lg:text-[32px] lg:leading-[38px]">{{ $title }}</h2>
    <div {{ $attributes->class('flex flex-col gap-3 text-body-m text-ink-secondary lg:text-body-l [&_a]:font-medium [&_a]:text-ink [&_a]:underline [&_a]:underline-offset-2 [&_strong]:font-semibold [&_strong]:text-ink') }}>{{ $slot }}</div>
</section>
