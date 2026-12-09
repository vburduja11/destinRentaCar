{{--
  Accordion of questions (Figma "Accordion" in the info pages). One open at a time, grid rows 0fr → 1fr,
  plus turns to minus (300 ms in-out). Each question has a link id so it can be shared.
--}}
@props(['faqs', 'prefix' => 'q', 'open' => null, 'filter' => false])
<div x-data="{ open: @js($open) }" {{ $attributes->class('rounded-[24px] bg-surface px-5 shadow-sm lg:px-7') }}>
    @foreach ($faqs as $i => $faq)
        @php $key = $prefix.'-'.\Illuminate\Support\Str::slug($faq->question); @endphp
        <div id="{{ $key }}" class="scroll-mt-28 border-b border-border last:border-b-0" data-faq data-text="{{ \Illuminate\Support\Str::lower($faq->question.' '.$faq->answer) }}" @if ($filter) x-show="matches($el)" x-transition.opacity.duration.200ms @endif>
            <h3>
                <button type="button" id="{{ $key }}-q" aria-controls="{{ $key }}-a" :aria-expanded="open === '{{ $key }}'" @click="open = open === '{{ $key }}' ? null : '{{ $key }}'" class="group flex w-full items-center gap-4 py-5 text-left">
                    <span class="flex-1 text-label-m font-medium text-ink lg:text-h4 lg:font-semibold">{{ $faq->question }}</span>
                    <span class="relative flex size-8 shrink-0 items-center justify-center rounded-full transition-colors duration-smooth ease-in-out" :class="open === '{{ $key }}' ? 'bg-gulf text-ink' : 'bg-subtle text-ink group-hover:bg-gulf/30'" aria-hidden="true">
                        <x-site-minus class="absolute size-4" />
                        <x-site-minus class="absolute size-4 transition-[rotate,opacity] duration-smooth ease-in-out" ::class="open === '{{ $key }}' ? 'rotate-180 opacity-0' : 'rotate-90'" />
                    </span>
                </button>
            </h3>
            <div id="{{ $key }}-a" role="region" aria-labelledby="{{ $key }}-q" class="drc-accordion" :class="open === '{{ $key }}' && 'is-open'">
                <div>
                    <div class="flex flex-col items-start gap-3 pb-5 pr-12">
                        <p class="text-body-s text-ink-secondary lg:text-body-m">{{ $faq->answer }}</p>
                        @if ($faq->pending)<x-policy-label variant="policy_pending" />@endif
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>
