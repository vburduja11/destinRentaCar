@php $business = app(\App\Domain\Settings\BusinessIdentity::class); @endphp
<x-site::page title="Manage my booking">
    <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">My booking</p>
    <h1 class="mt-3 text-[40px] font-semibold leading-[44px] tracking-[-0.03em] text-ink lg:text-[56px] lg:leading-[60px]">Manage my booking</h1>
    <p class="mt-4 max-w-[560px] text-body-l text-ink-secondary">Need to change dates, add a driver or extras? Have your booking number ready (it starts with DRC-) and reach us. We will update it with you.</p>
    <div class="mt-8 flex flex-col gap-3 sm:flex-row">
        @if ($business->phone())
            <x-site::button :href="'tel:'.$business->phoneE164()" icon="phone">Call or text {{ $business->phone() }}</x-site::button>
        @endif
        @if ($business->email())
            <x-site::button :href="'mailto:'.$business->email()" variant="white" icon="message" class="border border-border">Email {{ $business->email() }}</x-site::button>
        @endif
    </div>

    @if ($airports)
        <section class="mt-12 flex flex-col gap-5 rounded-[28px] bg-surface p-6 shadow-sm lg:p-8" aria-labelledby="airport-title" x-reveal>
            <div class="flex items-center gap-3">
                <span class="flex size-11 items-center justify-center rounded-full bg-brand-soft"><x-site-airport class="size-5 text-gulf-deep" aria-hidden="true" /></span>
                <h2 id="airport-title" class="text-h3 font-semibold text-ink">Picking up at the airport?</h2>
            </div>
            <p class="text-body-m text-ink-secondary">Airport pickup is self-service. Once your license is approved, the agreement is signed and the booking is paid in full, we park the car and send your details by email. They will also show here.</p>
            <ul class="grid gap-3 sm:grid-cols-2">
                <li class="flex flex-col gap-2 rounded-[20px] bg-brand-soft p-5">
                    <span class="flex items-center gap-2 text-label-m font-medium text-ink"><x-site-check class="size-4 text-gulf-deep" aria-hidden="true" />Good to go</span>
                    <span class="text-body-s text-ink-secondary">The lot, row and spot, the car’s make, color and plate, where the keys are and any code.</span>
                </li>
                <li class="flex flex-col gap-2 rounded-[20px] bg-subtle p-5">
                    <span class="flex items-center gap-2 text-label-m font-medium text-ink"><x-site-map-pin class="size-4 text-gulf-deep" aria-hidden="true" />Car dropped off</span>
                    <span class="text-body-s text-ink-secondary">On return day, park where your drop-off email says, leave the keys and tap “Car dropped off”. We inspect the car, then release your deposit hold.</span>
                </li>
            </ul>
        </section>
    @endif
</x-site::page>
