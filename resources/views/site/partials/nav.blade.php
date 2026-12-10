{{-- Desktop nav (Figma 274:1292). Fades in and slides down 12 px, 300 ms tide-out, 100 ms delay. --}}
@props(['business', 'current' => null])
<header {{ $attributes->class('drc-hero-nav relative z-20 flex h-14 items-center justify-between') }}>
    <x-site::logo />
    <nav aria-label="Main">
        <ul class="flex items-center gap-8 text-label-m font-medium text-ink">
            <li><a href="{{ route('book') }}" class="rounded-md py-1 transition-colors duration-quick ease-standard hover:text-gulf-deep">Rent a car</a></li>
            <li><a href="{{ route('cars.index') }}" class="rounded-md py-1 transition-colors duration-quick ease-standard hover:text-gulf-deep">Cars</a></li>
            <li><a href="{{ route('locations.index') }}" class="rounded-md py-1 transition-colors duration-quick ease-standard hover:text-gulf-deep">Locations</a></li>
            <li><a href="{{ route('how-it-works') }}" class="rounded-md py-1 transition-colors duration-quick ease-standard hover:text-gulf-deep">How it works</a></li>
            <li><a href="{{ route('faq') }}" class="rounded-md py-1 transition-colors duration-quick ease-standard hover:text-gulf-deep">FAQ</a></li>
            <li><a href="{{ route('booking.manage') }}" @if ($current === 'manage') aria-current="page" @endif @class(['relative rounded-md py-1 transition-colors duration-quick ease-standard hover:text-gulf-deep', 'after:absolute after:inset-x-1/4 after:-bottom-1.5 after:h-[3px] after:rounded-full after:bg-gulf' => $current === 'manage'])>My booking</a></li>
        </ul>
    </nav>
    @if ($business->phone())
        <a href="tel:{{ $business->phoneE164() }}" class="drc-press flex items-center gap-2 rounded-full bg-ink py-[11px] pl-4 pr-[18px] text-label-m font-medium text-white hover:bg-gulf-800">
            <x-site-phone class="size-[18px] text-gulf" aria-hidden="true" />
            Call or Text {{ $business->phone() }}
        </a>
    @endif
</header>
