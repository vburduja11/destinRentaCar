{{-- Manage My Booking shell (Figma 334:897 …): white header with the nav ("My booking" underlined), compact header on mobile. --}}
@php $business = app(\App\Domain\Settings\BusinessIdentity::class); @endphp
<x-site-layout :title="($title ?? 'My booking').' · '.$business->name()">
    <div class="min-h-dvh bg-bg">
        <div class="hidden border-b border-border bg-surface lg:block">
            <div class="mx-auto max-w-[1440px] px-20 py-4"><x-site::nav :business="$business" current="manage" /></div>
        </div>
        <header class="flex items-center gap-2 bg-surface px-5 pb-2 pt-[max(12px,env(safe-area-inset-top))] lg:hidden">
            <x-site::logo size="sm" />
            <span class="flex-1"></span>
            @if ($business->phone())
                <a href="tel:{{ $business->phoneE164() }}" class="drc-press flex size-11 items-center justify-center rounded-full bg-bg text-ink" aria-label="Call or text {{ $business->phone() }}"><x-site-phone class="size-5" aria-hidden="true" /></a>
            @endif
        </header>
        <main id="main" class="mx-auto w-full max-w-[1440px] px-5 pb-24 pt-6 lg:px-20 lg:pt-12">
            {{ $slot }}
        </main>
    </div>
</x-site-layout>
