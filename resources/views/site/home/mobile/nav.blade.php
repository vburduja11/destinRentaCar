{{-- Floating nav (Figma 292:3953): hides on scroll down, returns on scroll up (200 ms). --}}
<nav x-data="scrollNav" :class="hidden && 'is-hidden'" class="drc-hide-nav fixed inset-x-4 bottom-[max(16px,env(safe-area-inset-bottom))] z-40 lg:hidden" aria-label="Quick links">
    <ul class="flex items-center justify-between rounded-[32px] bg-ink p-2 shadow-md">
        <li><a href="{{ route('home') }}" aria-current="page" class="drc-press flex h-12 items-center gap-2 rounded-full bg-gulf pl-3.5 pr-[18px] text-label-m font-medium text-ink"><x-site-home class="size-[22px]" aria-hidden="true" />Home</a></li>
        <li><a href="{{ route('book') }}" class="drc-press flex size-12 items-center justify-center rounded-full text-white hover:bg-white/10" aria-label="Cars"><x-site-car-outline class="size-[22px]" aria-hidden="true" /></a></li>
        <li><a href="{{ route('booking.manage') }}" class="drc-press flex size-12 items-center justify-center rounded-full text-white hover:bg-white/10" aria-label="My booking"><x-site-receipt class="size-[22px]" aria-hidden="true" /></a></li>
        <li><a href="{{ route('faq') }}" class="drc-press flex size-12 items-center justify-center rounded-full text-white hover:bg-white/10" aria-label="Help"><x-site-info class="size-[22px]" aria-hidden="true" /></a></li>
        <li><button type="button" @click="$dispatch('open-sheet', 'contact')" aria-haspopup="dialog" class="drc-press flex size-12 items-center justify-center rounded-full bg-gulf text-ink" aria-label="Contact us"><x-site-message class="size-5" aria-hidden="true" /></button></li>
    </ul>
</nav>
