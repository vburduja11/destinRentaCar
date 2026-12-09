{{-- Mobile bottom sheets: pickup & return (293:2737), FAQ answer (293:3465), menu (306:1975), contact (342:4997). --}}

{{-- Where should we meet you? --}}
<x-site::sheet name="place" label="Where should we meet you?" eyebrow="Pickup & return" title="Where should we meet you?">
    <div x-data="{ chosen: null, which: 'place' }" x-effect="if (open) { chosen = payload?.current ?? '{{ $places[0]['code'] ?? 'office' }}'; which = payload?.which ?? 'place' }" class="flex flex-col gap-3 pb-1">
        <div class="grid grid-cols-2 rounded-full bg-subtle p-1" role="group" aria-label="Return place">
            <button type="button" @click="which = 'place'; $dispatch('place-elsewhere', false)" :aria-pressed="which === 'place'" class="rounded-full py-2.5 text-label-m font-medium transition-colors duration-quick" :class="which === 'place' ? 'bg-surface text-ink shadow-sm' : 'text-ink-secondary'">Same place</button>
            <button type="button" @click="which = 'returnPlace'; $dispatch('place-elsewhere', true)" :aria-pressed="which === 'returnPlace'" class="rounded-full py-2.5 text-label-m font-medium transition-colors duration-quick" :class="which === 'returnPlace' ? 'bg-surface text-ink shadow-sm' : 'text-ink-secondary'">Return elsewhere</button>
        </div>
        <ul class="flex flex-col gap-2.5" role="radiogroup" aria-label="Places">
            @foreach ($places as $p)
                <li>
                    <button type="button" role="radio" :aria-checked="chosen === '{{ $p['code'] }}'" @click="chosen = '{{ $p['code'] }}'" class="drc-selectable flex w-full items-center gap-3 rounded-[20px] border-[1.5px] p-3.5 text-left" :class="chosen === '{{ $p['code'] }}' ? 'border-gulf bg-brand-soft' : 'border-transparent bg-subtle'">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-surface"><x-dynamic-component :component="'site-'.$p['icon']" class="size-5 text-gulf-deep" aria-hidden="true" /></span>
                        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span class="flex items-center gap-2 text-label-m font-medium text-ink">{{ $p['title'] }}@if ($p['free'])<span class="rounded-full bg-gulf px-2 py-0.5 text-label-s">Free</span>@endif</span>
                            <span class="truncate text-caption font-medium text-ink-secondary">{{ $p['subtitle'] }}</span>
                        </span>
                        <span class="flex size-6 shrink-0 items-center justify-center rounded-full border-[1.5px]" :class="chosen === '{{ $p['code'] }}' ? 'border-ink bg-ink text-white' : 'border-border-strong bg-surface'" aria-hidden="true">
                            <x-site-check class="drc-check-pop size-3.5" x-show="chosen === '{{ $p['code'] }}'" />
                        </span>
                    </button>
                </li>
            @endforeach
        </ul>
        @if ($business->phone())
            <p class="flex items-center gap-2 text-caption font-medium text-ink-secondary"><x-site-info class="size-4" aria-hidden="true" />Need another spot? <a href="tel:{{ $business->phoneE164() }}" class="underline underline-offset-2">Call or text us.</a></p>
        @endif
        <x-site::button icon="" class="mb-1 w-full" @click="$dispatch('place-chosen', { code: chosen, which }); hide()">Continue</x-site::button>
    </div>
</x-site::sheet>

{{-- FAQ answer --}}
<x-site::sheet name="faq" label="Question and answer" eyebrow="FAQ">
    <x-slot:heading>
        <h2 class="text-[26px] font-semibold leading-8 tracking-[-0.02em] text-ink" x-text="$store.faq[payload?.index ?? 0]?.q"></h2>
    </x-slot:heading>
    <div class="flex flex-col gap-4 pb-1">
        <p class="text-body-l text-ink-secondary" x-text="$store.faq[payload?.index ?? 0]?.a"></p>
        <ul class="flex flex-col overflow-hidden rounded-[20px] bg-subtle">
            <template x-for="i in ($store.faq.length > 2 ? [((payload?.index ?? 0) + 1) % $store.faq.length, ((payload?.index ?? 0) + 2) % $store.faq.length] : [])" :key="i">
                <li class="border-b border-border last:border-b-0">
                    <button type="button" @click="payload = { name: 'faq', index: i }" class="flex w-full items-center gap-3 px-4 py-3.5 text-left text-label-m font-medium text-ink"><span class="flex-1" x-text="$store.faq[i].q"></span><x-site-chevron-right class="size-[18px] text-ink-secondary" aria-hidden="true" /></button>
                </li>
            </template>
        </ul>
        <div class="flex gap-2.5 pb-1">
            <a href="{{ route('faq') }}" class="drc-press flex h-12 flex-1 items-center justify-center rounded-full border-[1.5px] border-border-strong text-button-m font-semibold text-ink">All questions</a>
            @if ($business->phone())
                <a href="tel:{{ $business->phoneE164() }}" class="drc-press flex h-12 flex-1 items-center justify-center rounded-full bg-ink text-button-m font-semibold text-white">Call or Text</a>
            @endif
        </div>
    </div>
</x-site::sheet>

{{-- Menu --}}
<x-site::sheet name="menu" label="Menu" title="Menu">
    <div class="flex flex-col gap-3 pb-1">
        <ul class="grid grid-cols-2 gap-2.5">
            @foreach ([['car-outline', 'Rent a car', route('book')], ['delivery', 'Delivery & pickup', route('delivery')], ['info', 'How it works', route('how-it-works')], ['message', 'FAQ', route('faq')]] as [$icon, $text, $href])
                <li><a href="{{ $href }}" @click="hide()" class="drc-press flex h-full flex-col gap-3 rounded-[20px] bg-subtle p-3.5 text-label-m font-medium text-ink"><span class="flex size-10 items-center justify-center rounded-full bg-surface"><x-dynamic-component :component="'site-'.$icon" class="size-5 text-gulf-deep" aria-hidden="true" /></span>{{ $text }}</a></li>
            @endforeach
        </ul>
        <ul class="flex flex-col overflow-hidden rounded-[20px] bg-subtle">
            @foreach ([['user', 'About us', '#m-why-title'], ['plus', 'Extras', route('book')], ['file', 'Rental terms', route('legal', 'terms')], ['lock', 'Privacy', route('legal', 'privacy')], ['close', 'Cancellation', route('legal', 'cancellation')]] as [$icon, $text, $href])
                <li class="border-b border-border last:border-b-0"><a href="{{ $href }}" @click="hide()" class="flex items-center gap-3 px-4 py-3.5 text-label-m font-medium text-ink"><x-dynamic-component :component="'site-'.$icon" class="size-5 text-ink-secondary" aria-hidden="true" /><span class="flex-1">{{ $text }}</span><x-site-chevron-right class="size-[18px] text-ink-secondary" aria-hidden="true" /></a></li>
            @endforeach
        </ul>
        @if ($business->phone())
            <a href="tel:{{ $business->phoneE164() }}" class="drc-press flex h-12 items-center justify-center rounded-full bg-ink text-button-m font-semibold text-white">Call or Text {{ $business->phone() }}</a>
        @endif
        <p class="pb-1 text-center text-caption font-medium text-ink-secondary">{{ $business->addressOneLine() }}</p>
    </div>
</x-site::sheet>

{{-- Talk to us --}}
<x-site::sheet name="contact" label="Talk to us">
    <x-slot:heading>
        <h2 class="text-[26px] font-semibold leading-8 tracking-[-0.02em] text-ink">Talk to us</h2>
        <p class="text-caption font-medium text-ink-secondary">Call anytime, or message us your way.</p>
    </x-slot:heading>
    <template x-if="open"><x-site::contact-methods :business="$business" class="grid grid-cols-2 gap-2.5 pb-2 [&_a]:h-full [&_a]:flex-col [&_a]:items-start [&_a]:gap-3 [&_a]:rounded-[20px] [&_a]:bg-subtle [&_a]:p-3.5 [&_a>svg:last-child]:hidden" /></template>
</x-site::sheet>
