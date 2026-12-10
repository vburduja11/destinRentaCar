{{-- Figma: Admin top bar (375:1286), Desktop variant. Sits above the main area only. --}}
@php($newBookingUrl = auth()->user()?->can('reservations.edit') ? \App\Filament\Pages\NewBooking::getUrl() : null)
<header class="drc-topbar">
    <button type="button" class="drc-icon-btn drc-menu-btn" data-testid="open-menu" aria-label="Open menu" aria-controls="fi-main-sidebar"
        x-data x-on:click="$store.sidebar.open($event.currentTarget)">
        <x-filament::icon icon="heroicon-o-bars-3" class="size-[22px]" />
    </button>

    <form class="drc-search" role="search" method="get" action="{{ \App\Filament\Pages\Reservations::getUrl() }}" x-data
        x-on:keydown.slash.window="if (! ['INPUT','TEXTAREA','SELECT'].includes($event.target.tagName) && ! $event.target.isContentEditable) { $event.preventDefault(); $refs.q.focus() }">
        <x-filament::icon icon="drc-search" class="size-5 shrink-0" />
        <label for="drc-global-search" class="sr-only">Search</label>
        <input id="drc-global-search" x-ref="q" type="search" name="q" autocomplete="off"
            placeholder="Search booking #, name, phone, plate, Stripe ID" class="drc-search-input">
        <input type="hidden" name="tab" value="all">
        <kbd class="drc-search-kbd" aria-hidden="true">/</kbd>
    </form>

    <div class="flex-1"></div>

    <div class="relative" x-data="{ open: false }" x-on:keydown.escape="open = false" x-on:click.outside="open = false">
        <button type="button" class="drc-icon-btn" aria-label="Notifications" x-bind:aria-expanded="open" x-on:click="open = ! open">
            <x-filament::icon icon="drc-bell" class="size-[22px]" />
        </button>
        <div x-cloak x-show="open" x-transition.opacity class="drc-popover end-0 top-14 w-72" role="status">
            No notifications yet.
        </div>
    </div>

    {{-- Notion I8: one tap locks the shared counter iPad (signs out to the login screen). --}}
    <form method="POST" action="{{ filament()->getLogoutUrl() }}">
        @csrf
        <button type="submit" class="drc-icon-btn" data-testid="lock" aria-label="Lock the screen" title="Lock the screen">
            <x-filament::icon icon="drc-lock" class="size-[22px]" />
        </button>
    </form>

    @if ($newBookingUrl)
        <a href="{{ $newBookingUrl }}" class="drc-btn-primary">New booking <x-filament::icon icon="drc-arrow-right" class="size-5" /></a>
    @else
        <button type="button" class="drc-btn-primary" aria-disabled="true" title="Your role cannot make bookings">
            New booking <x-filament::icon icon="drc-arrow-right" class="size-5" />
        </button>
    @endif
</header>
