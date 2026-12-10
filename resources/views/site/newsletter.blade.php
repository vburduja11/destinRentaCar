{{-- Newsletter confirm / unsubscribe result (reached from the email links; kept out of search). --}}
<x-site::page :title="$heading">
    <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Newsletter</p>
    <h1 class="mt-3 text-[40px] font-semibold leading-[44px] tracking-[-0.03em] text-ink lg:text-[56px] lg:leading-[60px]">{{ $heading }}</h1>
    <p class="mt-4 text-body-l text-ink-secondary">{{ $body }}</p>
    <div class="mt-8"><x-site::button :href="route('home')">Back to the home page</x-site::button></div>
</x-site::page>
