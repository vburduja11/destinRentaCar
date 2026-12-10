{{-- Cookie consent (SEO part 6): only when a GA4 ID is set. Analytics load after "Accept"; "Decline" keeps the site cookie-free for analytics. --}}
<div data-cookie-consent x-data="cookieConsent" x-show="open" x-cloak x-transition.opacity.duration.200ms
    class="fixed inset-x-3 bottom-3 z-[90] mx-auto flex max-w-[560px] flex-col gap-3 rounded-3xl bg-ink p-5 text-white shadow-lg sm:flex-row sm:items-center sm:gap-4"
    role="region" aria-label="Cookie choice">
    <p class="flex-1 text-body-s text-on-deep-soft">We use cookies to see which pages help people book. Nothing is measured unless you accept. <a href="{{ route('legal', 'privacy') }}" class="font-medium text-white underline underline-offset-2">Privacy</a></p>
    <div class="flex shrink-0 gap-2">
        <button type="button" @click="choose('denied')" class="drc-press h-11 rounded-full border-[1.5px] border-white/40 px-5 text-button-m font-semibold text-white">Decline</button>
        <button type="button" @click="choose('granted')" class="drc-press h-11 rounded-full bg-gulf px-5 text-button-m font-semibold text-ink">Accept</button>
    </div>
</div>
