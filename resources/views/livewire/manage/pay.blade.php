{{-- Pay link page: the balance of a booking, in full, in Stripe's Payment Element (same card as booking step 6). --}}
@php use App\Support\LocalTime; @endphp
<div class="mx-auto flex max-w-[1120px] flex-col gap-6">
    <div class="flex flex-col gap-2">
        @include('livewire.manage.parts.back', ['number' => $r->number])
        <h1 class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[48px]">Pay for your booking</h1>
        <p class="text-body-m text-ink-secondary">Your car is kept for you. Paying in full confirms booking {{ $r->number }}.</p>
    </div>

    <div class="grid grid-cols-[minmax(0,1fr)] items-start gap-6 lg:grid-cols-[minmax(0,1fr)_400px]">
        @if ($owed === 0)
            <section class="flex flex-col gap-3 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6" role="status">
                <h2 class="text-h4 font-semibold text-ink">Nothing to pay</h2>
                <p class="text-body-m text-ink-secondary">This booking is paid in full.</p>
                <x-site::button :href="route('manage.dashboard', $r->number)" class="w-fit">Back to my booking</x-site::button>
            </section>
        @else
            <div x-data="stripePayment" data-apple-pay="{{ app(\App\Domain\Payments\PaymentMethods::class)->wallets()['applePay'] }}" data-google-pay="{{ app(\App\Domain\Payments\PaymentMethods::class)->wallets()['googlePay'] }}" data-stripe-key="{{ $stripeKey }}" data-client-secret="{{ $clientSecret }}" data-return-url="{{ route('manage.pay', $r->number) }}"
                 data-font="{{ Vite::asset('resources/fonts/geist/Geist-Variable.woff2') }}" data-name="{{ $r->customer?->name }}" class="flex flex-col gap-5">
                <section class="flex flex-col gap-4 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6" aria-labelledby="pay-method">
                    <div class="flex items-center justify-between gap-3">
                        <h2 id="pay-method" class="text-h4 font-semibold text-ink">Payment method</h2>
                        <p class="flex items-center gap-1.5 text-caption font-medium text-ink-secondary"><x-site-lock class="size-3.5" aria-hidden="true" />Secured by Stripe</p>
                    </div>
                    <div wire:ignore>
                        <div x-ref="element" class="min-h-[220px]" :aria-busy="ready ? 'false' : 'true'">
                            <div x-show="!ready" class="flex flex-col gap-3" aria-hidden="true">
                                <div class="h-[74px] animate-pulse rounded-2xl bg-subtle motion-reduce:animate-none"></div>
                                <div class="h-14 animate-pulse rounded-2xl bg-subtle motion-reduce:animate-none"></div>
                            </div>
                        </div>
                    </div>
                    @unless ($stripeKey)
                        <p class="rounded-2xl bg-warning-bg px-4 py-3 text-body-s text-ink" role="alert">Online payment is not switched on yet. Please call us to pay.</p>
                    @endunless
                    <p class="text-caption text-ink-secondary">Card details go straight to Stripe and never touch our server.</p>
                    @if ($accepted = app(\App\Domain\Payments\PaymentMethods::class)->accepted())<p class="text-caption text-ink-secondary">We accept {{ lcfirst($accepted) }}.</p>@endif
                </section>
                <div x-show="error" x-cloak class="drc-error flex gap-3 rounded-2xl bg-error-bg px-4 py-3.5" role="alert">
                    <x-site-info class="mt-0.5 size-5 shrink-0 text-error" aria-hidden="true" />
                    <div class="flex flex-col gap-0.5">
                        <p class="text-label-m font-semibold text-error">Your card was not charged</p>
                        <p class="text-body-s text-ink" x-text="error"></p>
                    </div>
                </div>
                @error('payment')
                    <p class="drc-error flex gap-2 rounded-2xl bg-warning-bg px-4 py-3 text-body-s text-ink" role="alert"><x-site-info class="mt-0.5 size-4 shrink-0 text-warning" aria-hidden="true" />{{ $message }}</p>
                @enderror
                <x-site::button type="button" size="lg" class="w-full" data-pay @click="submit()" ::disabled="busy" ::aria-busy="busy" icon="">
                    <span x-show="!busy" class="flex items-center gap-2.5">Pay {{ $amount }} now<x-site-arrow-right class="size-5" aria-hidden="true" /></span>
                    <span x-show="busy" x-cloak class="flex items-center gap-2.5"><span class="size-5 animate-spin rounded-full border-2 border-white/30 border-t-white motion-reduce:animate-none" aria-hidden="true"></span>Working…</span>
                </x-site::button>
            </div>
        @endif

        <aside class="flex flex-col gap-3 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6" aria-labelledby="pay-summary">
            <h2 id="pay-summary" class="text-h4 font-semibold text-ink">{{ $r->vehicleClass->displayName() }}</h2>
            <p class="text-body-s text-ink-secondary">{{ LocalTime::format($r->pickup_at, 'M j, g:i A') }} → {{ LocalTime::format($r->return_at, 'M j, g:i A') }}</p>
            <div class="flex items-end justify-between gap-3 border-t border-border pt-4">
                <p class="text-label-l font-semibold text-ink">To pay</p>
                <p class="text-[32px] font-semibold leading-9 tracking-[-0.02em] tabular-nums text-ink">{{ $amount }}</p>
            </div>
            <p class="text-caption text-ink-secondary">Paid in full by one card. The deposit hold is placed at pickup.</p>
        </aside>
    </div>
</div>
