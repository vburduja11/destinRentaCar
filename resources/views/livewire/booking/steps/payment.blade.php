{{-- Step 6 · Payment (Figma 316:1436, states 316:1677). Stripe's Payment Element sits in our card; card data never reaches our server. --}}
@php
    use App\Support\Money;
    $card = 'flex flex-col gap-5 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6';
    $amount = Money::format($hold?->total_cents);
    $deposit = $this->depositCents();
    $airport = in_array($pickupPlace, ['vps', 'ecp', 'dts'], true);
@endphp
{{-- Analytics (SEO part 6): checkout started, once per step render; no-op without GA4 consent. --}}
<div class="flex flex-col gap-5" x-data x-init="window.drcTrack?.('begin_checkout', { currency: 'USD', value: {{ ($hold?->total_cents ?? 0) / 100 }} })">
    <div class="flex flex-col gap-1.5">
        <p class="hidden text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep lg:block">Step {{ $stepNumber }} of 8 · Payment</p>
        <h1 class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[48px] lg:leading-[52px]">Pay for your rental</h1>
        <p class="text-body-m text-ink-secondary">You pay the full rental total now. The security deposit is a separate hold {{ $airport ? 'before pickup' : 'at pickup' }}.</p>
    </div>

    <div x-data="stripePayment" data-apple-pay="{{ app(\App\Domain\Payments\PaymentMethods::class)->wallets()['applePay'] }}" data-google-pay="{{ app(\App\Domain\Payments\PaymentMethods::class)->wallets()['googlePay'] }}" data-stripe-key="{{ $stripeKey }}" data-client-secret="{{ $clientSecret }}" data-return-url="{{ route('book.return') }}"
         data-font="{{ Vite::asset('resources/fonts/geist/Geist-Variable.woff2') }}" data-name="{{ $renter['name'] }}" data-email="{{ $renter['email'] }}" @stripe-submit.window="submit()" class="flex flex-col gap-5">
        <section class="{{ $card }}" aria-labelledby="pay-method">
            <div class="flex items-center justify-between gap-3">
                <h2 id="pay-method" class="text-h4 font-semibold text-ink">Payment method</h2>
                <p class="flex items-center gap-1.5 text-caption font-medium text-ink-secondary"><x-site-lock class="size-3.5" aria-hidden="true" />Secured by Stripe</p>
            </div>

            <div wire:ignore>
                <div x-ref="element" class="min-h-[220px]" aria-busy="true" :aria-busy="ready ? 'false' : 'true'">
                    <div x-show="!ready" class="flex flex-col gap-3" aria-hidden="true">
                        <div class="h-[74px] animate-pulse rounded-2xl bg-subtle motion-reduce:animate-none"></div>
                        <div class="h-14 animate-pulse rounded-2xl bg-subtle motion-reduce:animate-none"></div>
                        <div class="grid grid-cols-2 gap-4"><div class="h-14 animate-pulse rounded-2xl bg-subtle motion-reduce:animate-none"></div><div class="h-14 animate-pulse rounded-2xl bg-subtle motion-reduce:animate-none"></div></div>
                    </div>
                </div>
            </div>
            @unless ($stripeKey)
                <p class="rounded-2xl bg-warning-bg px-4 py-3 text-body-s text-ink" role="alert">Online payment is not switched on yet. Please call us to finish your booking.</p>
            @endunless
            <p class="text-caption text-ink-secondary">Card details go straight to Stripe and never touch our server.</p>
            @if ($accepted = app(\App\Domain\Payments\PaymentMethods::class)->accepted())<p class="text-caption text-ink-secondary">We accept {{ lcfirst($accepted) }}.</p>@endif
        </section>

        {{-- 05b · Declined --}}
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

        {{-- 05b · Processing: the button holds the state; the bank check opens in Stripe's own window --}}
        <x-site::button type="button" size="lg" class="w-full max-lg:hidden" data-pay @click="submit()" ::disabled="busy" ::aria-busy="busy" icon="">
            <span x-show="!busy" class="flex items-center gap-2.5">Pay {{ $amount }} now<x-site-arrow-right class="size-5" aria-hidden="true" /></span>
            <x-site::wave-loader x-show="busy" x-cloak :status="false" label="Paying…" />
        </x-site::button>
        <p x-show="busy" x-cloak class="text-center text-body-s text-ink-secondary" role="status">Please keep this page open. If your bank asks you to confirm, finish there to complete payment.</p>
    </div>

    <section class="{{ $card }}" aria-labelledby="pay-deposit">
        <div class="flex items-start gap-3">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-soft text-gulf-deep"><x-site-shield class="size-5" aria-hidden="true" /></span>
            <div class="flex flex-1 flex-wrap items-center justify-between gap-2">
                <h2 id="pay-deposit" class="text-h4 font-semibold text-ink">Security deposit, separate from what you pay now</h2>
                @if ($deposit === null)<x-policy-label variant="policy_pending" />@endif
            </div>
        </div>
        <p class="text-body-m text-ink-secondary">
            A refundable hold{{ $deposit !== null ? ' of '.Money::format($deposit) : '' }} is placed on your card {{ $airport ? 'before your airport pickup' : 'at pickup' }}, not today. It is released after the car is returned and checked.@if ($deposit === null) We confirm the amount before pickup.@endif
        </p>
        <div class="flex gap-3 rounded-2xl bg-info-bg px-4 py-3.5">
            <x-site-info class="mt-0.5 size-5 shrink-0 text-info" aria-hidden="true" />
            <div><p class="text-label-m font-medium text-info">Paying with a debit card?</p><p class="text-body-s text-ink">Debit cards may need extra checks and the hold can take longer to come back to your account.</p></div>
        </div>
    </section>
</div>
