{{-- 404: "stuck in the sand" — the car rocks in place, wheels spin, sand puffs (D7 signature moment). --}}
<x-site::page title="Page not found">
    <div class="flex flex-col items-center text-center">
        <div class="relative h-[150px] w-[280px]" aria-hidden="true">
            <div class="drc-stuck absolute inset-x-6 top-4 text-ink"><x-site::car-drawing class="w-full" /></div>
            <span class="drc-puff absolute bottom-6 left-12 size-5 rounded-full bg-sand"></span>
            <span class="drc-puff absolute bottom-7 right-14 size-4 rounded-full bg-border-strong [animation-delay:.4s]"></span>
            <div class="absolute inset-x-0 bottom-0 h-10 rounded-[50%] bg-warning-bg"></div>
        </div>
        <p class="mt-6 text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Error 404</p>
        <h1 class="mt-3 text-[40px] font-semibold leading-[44px] tracking-[-0.03em] text-ink">We got stuck in the sand.</h1>
        <p class="mt-3 max-w-[460px] text-body-l text-ink-secondary">That page is not here. Let us get you back on the road.</p>
        <div class="mt-8 flex flex-col gap-3 sm:flex-row">
            <x-site::button :href="route('home')">Back home</x-site::button>
            <x-site::button :href="route('book')" variant="white" class="border border-border">Find a car</x-site::button>
        </div>
    </div>
</x-site::page>
