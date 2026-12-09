{{-- Legal pages. The wording comes from the owner; until then the page says so and never invents terms. --}}
@php
    $business = app(\App\Domain\Settings\BusinessIdentity::class);
    $title = ['terms' => 'Rental terms', 'privacy' => 'Privacy', 'cancellation' => 'Cancellation'][$page];
@endphp
<x-site::page :title="$title">
    <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Legal</p>
    <h1 class="mt-3 text-[40px] font-semibold leading-[44px] tracking-[-0.03em] text-ink lg:text-[56px] lg:leading-[60px]">{{ $title }}</h1>
    <div class="mt-6 flex items-start gap-3 rounded-3xl bg-surface p-5 shadow-sm">
        <x-site-info class="mt-0.5 size-5 shrink-0 text-gulf-deep" aria-hidden="true" />
        <p class="text-body-m text-ink-secondary">This page is being prepared. You will see the full {{ strtolower($title) }} before you pay.
            @if ($business->phone())
                Questions? Call or text <a href="tel:{{ $business->phoneE164() }}" class="font-medium text-ink underline underline-offset-2">{{ $business->phone() }}</a>.
            @endif
        </p>
    </div>
</x-site::page>
