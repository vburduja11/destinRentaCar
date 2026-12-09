{{--
  Bottom sheet (mobile). Opens on window event "open-sheet" with this name (or {name: ...}).
  Slides up 300 ms tide-out, backdrop fades to 40%, drag the handle down or press Escape to close,
  focus moves into the sheet and back to the button that opened it.
--}}
@props(['name', 'label', 'eyebrow' => null, 'title' => null])
<div x-data="sheet()" x-cloak
    @open-sheet.window="if (($event.detail?.name ?? $event.detail) === '{{ $name }}') { payload = $event.detail; show() }"
    @close-sheets.window="hide()"
    @keydown.escape.window="open && hide()"
    {{ $attributes->class('lg:hidden') }}>
    <div x-show="open" x-transition:enter="drc-scrim-enter" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
        x-transition:leave="drc-scrim-enter" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
        @click="hide()" class="fixed inset-0 z-50 bg-ink/40" aria-hidden="true"></div>
    <div x-show="open" x-ref="panel"
        x-transition:enter="drc-sheet-enter" x-transition:enter-start="drc-sheet-from" x-transition:enter-end="drc-sheet-to"
        x-transition:leave="drc-sheet-enter" x-transition:leave-start="drc-sheet-to" x-transition:leave-end="drc-sheet-from"
        :style="dragY ? `transform: translateY(${dragY}px); transition: none` : ''"
        role="dialog" aria-modal="true" aria-label="{{ $label }}"
        class="fixed inset-x-0 bottom-0 z-50 flex max-h-[92dvh] flex-col rounded-t-[28px] bg-surface pb-[max(16px,env(safe-area-inset-bottom))] shadow-lift">
        <div class="flex shrink-0 cursor-grab touch-none justify-center pb-2 pt-2.5" @touchstart="dragStart($event)" @touchmove="dragMove($event)" @touchend="dragEnd()" @pointerdown="dragStart($event)" @pointermove="startY !== null && dragMove($event)" @pointerup="dragEnd()" aria-hidden="true">
            <span class="h-1 w-9 rounded-full bg-border-strong"></span>
        </div>
        <div class="flex shrink-0 items-start gap-3 px-5 pb-4">
            <div class="flex min-w-0 flex-1 flex-col gap-1">
                @if ($eyebrow)<p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">{{ $eyebrow }}</p>@endif
                @isset($heading){{ $heading }}@else<h2 class="text-[26px] font-semibold leading-8 tracking-[-0.02em] text-ink">{{ $title }}</h2>@endisset
            </div>
            <button type="button" x-ref="close" @click="hide()" class="drc-press flex size-11 shrink-0 items-center justify-center rounded-full bg-subtle text-ink" aria-label="Close"><x-site-close class="size-5" aria-hidden="true" /></button>
        </div>
        <div class="min-h-0 overflow-y-auto overscroll-contain px-5">
            {{ $slot }}
        </div>
    </div>
</div>
