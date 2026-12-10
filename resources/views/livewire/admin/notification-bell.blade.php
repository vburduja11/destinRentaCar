{{-- Top bar bell (Figma 375:1286): the "Needs you" queues and cars to mark ready, with a count badge. --}}
<div class="relative" wire:poll.60s x-data="{ open: false }" x-on:keydown.escape="open = false" x-on:click.outside="open = false">
    <button type="button" class="drc-icon-btn relative" x-bind:aria-expanded="open" x-on:click="open = ! open" aria-haspopup="true"
        aria-label="{{ $total > 0 ? 'Notifications: '.$total.' '.($total === 1 ? 'item needs' : 'items need').' you' : 'Notifications: nothing needs you' }}">
        <x-filament::icon icon="drc-bell" class="size-[22px]" />
        @if ($total > 0)
            <span data-bell-count="{{ $total }}" class="absolute -end-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-error px-1 text-[11px] font-semibold leading-none text-white" aria-hidden="true">{{ $total > 99 ? '99+' : $total }}</span>
        @endif
    </button>
    <div x-cloak x-show="open" x-transition.opacity class="drc-popover end-0 top-14 w-80 !p-2">
        <p class="px-3 pb-1 pt-2 text-label-s font-semibold uppercase tracking-[0.12em] text-ink-secondary">Needs you</p>
        @forelse ($items as $item)
            <a href="{{ $item['url'] }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-admin-body text-ink hover:bg-subtle focus-visible:outline-2 focus-visible:outline-gold">
                <span class="flex size-8 shrink-0 items-center justify-center rounded-full {{ $item['tone'] }}"><x-filament::icon :icon="$item['icon']" class="size-4" /></span>
                <span class="flex-1">{{ $item['label'] }}</span>
                <span class="rounded-full bg-ink px-2 py-0.5 text-label-s font-semibold tabular-nums text-white">{{ $item['count'] }}</span>
            </a>
        @empty
            <p class="px-3 py-3 text-admin-body text-ink-secondary" role="status">Nothing needs you right now.</p>
        @endforelse
    </div>
</div>
