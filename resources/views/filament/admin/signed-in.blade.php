{{-- Figma: Admin sidebar › Signed in (375:1101). Opens a small menu: Account (password, two-step login) and Sign out. --}}
@php
    $user = filament()->auth()->user();
    $initials = collect(preg_split('/\s+/', trim((string) $user?->name)))
        ->filter(fn ($w) => preg_match('/^\p{L}{2,}/u', $w))
        ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))
        ->pipe(fn ($c) => $c->first() . ($c->count() > 1 ? $c->last() : ''));
    $role = $user?->getRoleNames()->first();
@endphp
@if ($user)
    <div class="drc-signed-in" x-data="{ open: false }" x-on:keydown.escape="open = false" x-on:click.outside="open = false">
        <div x-cloak x-show="open" x-transition.opacity class="drc-popover bottom-full start-2.5 end-2.5 mb-2" id="drc-user-menu">
            <a href="{{ filament()->getProfileUrl() }}" class="drc-popover-item" data-testid="account">Account &amp; two-step login</a>
            <form method="POST" action="{{ filament()->getLogoutUrl() }}">
                @csrf
                <button type="submit" class="drc-popover-item" data-testid="sign-out">Sign out</button>
            </form>
        </div>
        <button type="button" class="drc-signed-in-btn" data-testid="user-menu" aria-controls="drc-user-menu" x-bind:aria-expanded="open" x-on:click="open = ! open">
            <span class="drc-avatar" aria-hidden="true">{{ $initials }}</span>
            <span class="drc-who">
                <span class="drc-who-name">{{ $user->name }}</span>
                @if ($role)<span class="drc-who-role">{{ $role }}</span>@endif
            </span>
            <x-filament::icon icon="drc-chevron-down" class="size-[18px] shrink-0" />
        </button>
    </div>
@endif
