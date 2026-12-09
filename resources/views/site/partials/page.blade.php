{{-- Shell for site pages: desktop nav and footer, compact mobile header. `wide` hands the full width to the page (info pages). --}}
@props(['title', 'description' => null, 'wide' => false])
@php $business = app(\App\Domain\Settings\BusinessIdentity::class); @endphp
<x-site-layout :title="$title.' · '.$business->name()" :description="$description">
    <div @class(["mx-auto hidden pt-6 lg:block", "max-w-[1440px] px-20" => $wide, "max-w-[1280px] px-10" => ! $wide])><x-site::nav :business="$business" /></div>
    <header class="flex items-center gap-2 px-5 pb-2 pt-[max(12px,env(safe-area-inset-top))] lg:hidden">
        <x-site::logo size="sm" />
        <span class="flex-1"></span>
        @if ($business->phone())
            <a href="tel:{{ $business->phoneE164() }}" class="drc-press flex size-11 items-center justify-center rounded-full bg-surface text-ink shadow-sm" aria-label="Call or text {{ $business->phone() }}"><x-site-phone class="size-5" aria-hidden="true" /></a>
        @endif
    </header>
    <main id="main" @class(["w-full", "mx-auto max-w-[880px] px-5 pb-24 pt-10 lg:px-10 lg:pt-20" => ! $wide])>
        {{ $slot }}
    </main>
    <x-site::footer :business="$business" class="hidden lg:block" />
    <x-site::contact-launcher :business="$business" class="max-lg:hidden" />
</x-site-layout>
