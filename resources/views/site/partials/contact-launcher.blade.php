{{--
  Contact launcher, fixed bottom-right on desktop (Figma 342:2643 closed, 342:3054 open).
  Panel grows from the button (scale 0.96 → 1 + fade, 250 ms pop); options fade up 40 ms apart.
--}}
@props(['business'])
<div id="contact" {{ $attributes->class('fixed bottom-8 right-8 z-40 flex flex-col items-end gap-3') }} x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
    <div x-cloak x-show="open" x-transition:enter="drc-launch-enter" x-transition:enter-start="drc-launch-from" x-transition:enter-end="drc-launch-to"
        x-transition:leave="transition-opacity duration-quick" x-transition:leave-end="opacity-0"
        id="contact-panel" role="dialog" aria-label="Talk to us" class="w-[320px] origin-bottom-right rounded-3xl bg-surface px-3 pb-3 pt-4 shadow-md">
        <div class="flex flex-col gap-0.5 px-2 pb-2">
            <p class="text-h4 font-semibold text-ink">Talk to us</p>
            <p class="text-caption font-medium text-ink-secondary">{{ $business->name() }} · we usually reply fast</p>
        </div>
        <template x-if="open"><x-site::contact-methods :business="$business" /></template>
    </div>
    <button type="button" @click="open = ! open" :aria-expanded="open" aria-controls="contact-panel" class="drc-press flex size-[60px] items-center justify-center rounded-full bg-ink text-white shadow-md hover:bg-gulf-800">
        <span class="sr-only" x-text="open ? 'Close contact options' : 'Contact us'">Contact us</span>
        <x-site-message x-show="! open" class="size-[26px] text-gulf" aria-hidden="true" />
        <x-site-close x-cloak x-show="open" class="size-[26px]" aria-hidden="true" />
    </button>
</div>
