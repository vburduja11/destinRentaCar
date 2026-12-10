{{-- "Continue on your phone" link used after the car hold ended (QA BUG-13). --}}
<x-site-layout title="This link has run out · Destin Rent A Car">
    <main id="main" class="mx-auto flex min-h-dvh max-w-[560px] flex-col items-start justify-center gap-4 px-6 py-16">
        <h1 class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink">This link has run out</h1>
        <p class="text-body-m text-ink-secondary">The car is no longer held for this link. Start again on this phone, or go back to your computer.</p>
        <x-site::button :href="route('book')">Find a car</x-site::button>
    </main>
</x-site-layout>
