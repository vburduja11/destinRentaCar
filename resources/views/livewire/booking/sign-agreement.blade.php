{{-- Step 7 · Rental agreement & signature (Figma 316:1768 desktop). Read-only once signed. --}}
@php
    use App\Domain\Agreements\AgreementSigning;
    use App\Support\LocalTime;
    use App\Support\Money;
    $reservation = $this->reservation;
    $agreement = $this->agreement;
    $class = $reservation->vehicleClass;
    $signed = $agreement->isSigned();
    $policy = app(\App\Domain\Settings\Policy::class);
    $where = fn ($loc, $address, $zip) => $loc->name ?? (trim(($address ?? '').($zip ? ($address ? ', ' : '').'ZIP '.$zip : '')) ?: 'To be confirmed');
    $pickupWhere = $where($reservation->pickupLocation, $reservation->pickup_address, $reservation->pickup_zip);
    $returnWhere = $reservation->return_location_id === $reservation->pickup_location_id && $reservation->return_address === $reservation->pickup_address
        ? 'Same as pickup' : $where($reservation->returnLocation, $reservation->return_address, $reservation->return_zip);
    $lines = is_array($reservation->quote['lines'] ?? null) ? $reservation->quote['lines'] : [];
    $card = 'rounded-[28px] bg-surface p-6 shadow-sm';
@endphp
<div class="min-h-dvh bg-bg">
    @include('site.booking.parts.stepper', ['current' => 7, 'signed' => $signed])

    <main id="main" class="mx-auto grid w-full max-w-[1440px] gap-6 px-4 pb-24 pt-5 lg:grid-cols-[minmax(0,1fr)_432px] lg:gap-8 lg:px-[60px] lg:pt-10">
        <div class="drc-step-in flex min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-2">
                <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Step 7 of 8 · Agreement</p>
                <h1 class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[48px]">Sign your rental agreement</h1>
                <p class="text-body-m text-ink-secondary">The agreement is finalized at pickup, when we add mileage and fuel.</p>
            </div>

            @if ($signed)
                <section class="flex items-start gap-3 rounded-[28px] bg-success-bg p-6" aria-labelledby="signed-title">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-gulf text-ink"><x-site-check class="size-4" aria-hidden="true" /></span>
                    <div>
                        <h2 id="signed-title" class="text-label-m font-semibold text-ink">You signed this agreement</h2>
                        <p class="text-body-s text-ink-secondary">{{ $agreement->number }} · version {{ $agreement->version }} · {{ LocalTime::format($agreement->renter_signed_at, 'M j, Y · g:i A') }}. Signed copies can’t be changed. If something needs to change, call us and we issue a new version.</p>
                    </div>
                </section>
            @endif

            <section class="{{ $card }} flex flex-col gap-4" aria-labelledby="terms-title">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="terms-title" class="text-h4 font-semibold text-ink">Rental agreement · {{ $agreement->number }}</h2>
                    <span class="text-caption font-medium text-ink-secondary">Version {{ $agreement->version }}</span>
                </div>
                <div tabindex="0" role="region" aria-label="Rental terms" class="drc-terms max-h-[420px] overflow-y-auto rounded-2xl bg-subtle px-5 py-4 text-body-s text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gulf-deep">
                    {!! $agreement->terms_html !!}
                </div>
                <p class="text-caption text-ink-secondary">Florida law: your own insurance is primary (§ 627.7263). Scroll to read every section. We email you a copy.</p>
            </section>

            <section class="{{ $card }} flex flex-col gap-2" aria-labelledby="initials-title">
                <h2 id="initials-title" class="text-h4 font-semibold text-ink">Initial the key terms</h2>
                <ul class="flex flex-col">
                    @foreach (AgreementSigning::KEY_TERMS as $key => [$label, $rule])
                        @php $value = $agreement->initials[$key] ?? $initials[$key] ?? null; @endphp
                        <li wire:key="term-{{ $key }}" class="flex flex-col gap-1 border-border py-3 [&:not(:last-child)]:border-b">
                            <div class="flex items-center justify-between gap-4">
                                <span class="text-body-m text-ink">{{ AgreementSigning::termLabel($key) }} @unless ($policy->isApproved($rule))<x-policy-label variant="policy_pending" />@endunless</span>
                                <button type="button" @if (! $signed) wire:click="initial('{{ $key }}')" @else disabled @endif
                                    aria-pressed="{{ $value ? 'true' : 'false' }}" aria-label="{{ $value ? 'Initialed '.$value.': '.AgreementSigning::termLabel($key).'. Tap to undo' : 'Initial: '.AgreementSigning::termLabel($key) }}"
                                    @class([
                                        'drc-press h-11 w-24 shrink-0 rounded-xl border-[1.5px] text-label-m font-medium transition-colors',
                                        'border-gulf bg-brand-soft text-ink' => $value,
                                        'border-border-strong text-ink-secondary hover:bg-subtle' => ! $value,
                                        'drc-error-ring border-error' => $errors->has('initials.'.$key),
                                    ])>{{ $value ?: 'Initials' }}</button>
                            </div>
                            @error('initials.'.$key)<p class="drc-error text-caption font-medium text-error">{{ $message }}</p>@enderror
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="{{ $card }} flex flex-col gap-4" aria-labelledby="sign-title"
                @unless ($signed) x-data="signaturePad('signature')" @endunless>
                <div class="flex items-center justify-between">
                    <h2 id="sign-title" class="text-h4 font-semibold text-ink">{{ $signed ? 'Your signature' : 'Sign here' }}</h2>
                    @unless ($signed)<button type="button" x-on:click="clear()" class="rounded-md text-label-s font-medium text-gulf-deep hover:underline">Clear</button>@endunless
                </div>
                <div class="relative rounded-2xl border-[1.5px] border-dashed {{ $errors->has('signature') ? 'border-error' : 'border-border-strong' }} bg-subtle">
                    @if ($signed)
                        <svg viewBox="0 0 600 200" class="block h-auto w-full" role="img" aria-label="Signature of {{ $reservation->customer?->name }}"><path d="{{ $agreement->signaturePath('renter') }}" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="text-ink" /></svg>
                    @else
                        <canvas x-ref="canvas" wire:ignore width="600" height="200" class="block h-auto w-full touch-none cursor-crosshair" role="img" aria-label="Signature pad: draw your signature with a finger, stylus or mouse"></canvas>
                        <p x-show="empty" class="pointer-events-none absolute inset-x-0 top-0 bottom-[22%] flex items-center justify-center text-body-s text-ink-secondary sm:text-body-m">Sign here with a finger or mouse</p>
                    @endif
                    <div class="pointer-events-none absolute inset-x-[10%] bottom-[14%] border-t border-border-strong sm:bottom-[22%]" aria-hidden="true"></div>
                    <p class="pointer-events-none absolute bottom-2 left-[10%] hidden text-caption font-medium text-ink-secondary sm:block">{{ $reservation->customer?->name }} · {{ LocalTime::format($agreement->renter_signed_at ?? now(), 'M j, Y') }}</p>
                </div>
                <p class="-mt-2 text-caption font-medium text-ink-secondary sm:hidden">{{ $reservation->customer?->name }} · {{ LocalTime::format($agreement->renter_signed_at ?? now(), 'M j, Y') }}</p>
                @error('signature')<p class="drc-error text-caption font-medium text-error">{{ $message }}</p>@enderror
                <label class="flex items-start gap-3 text-body-m text-ink">
                    <input type="checkbox" wire:model="consent" @checked($signed) @disabled($signed) class="mt-0.5 size-5 shrink-0 rounded border-border-strong text-ink focus:ring-gulf-deep">
                    <span>I agree to sign electronically. My e-signature has the same effect as a handwritten one.</span>
                </label>
                @error('consent')<p class="drc-error text-caption font-medium text-error">{{ $message }}</p>@enderror
            </section>

            @if ($mayWait && ! $signed)
                <div class="flex items-start gap-3 rounded-[28px] bg-brand-soft px-6 py-4">
                    <x-site-sign class="mt-0.5 size-5 shrink-0 text-gulf-deep" aria-hidden="true" />
                    <p class="text-body-s text-ink-secondary"><span class="block text-label-m font-medium text-ink">Rather sign at pickup?</span>You can sign on the counter iPad when you collect the car. <a href="{{ $confirmationUrl }}" class="font-medium text-ink underline underline-offset-2">Skip for now</a></p>
                </div>
            @endif
        </div>

        <aside aria-label="Your trip">
            <div class="sticky top-24 flex flex-col gap-5 rounded-[28px] bg-surface p-6 shadow-sm">
                <h2 class="text-h4 font-semibold text-ink">Your trip</h2>
                <div class="flex items-center gap-3">
                    <span class="h-[60px] w-[84px] shrink-0 overflow-hidden rounded-xl bg-subtle">@if ($class->imageUrl())<img src="{{ $class->imageUrl() }}" alt="" width="84" height="60" class="size-full object-cover">@endif</span>
                    <div class="min-w-0">
                        <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">{{ $class->category->singular() }}</p>
                        <p class="flex items-center gap-2 text-label-m font-medium text-ink">@if ($class->makeLogoUrl())<img src="{{ $class->makeLogoUrl() }}" alt="" width="30" height="14" class="h-3 w-auto">@endif{{ $class->displayName() }}</p>
                    </div>
                </div>
                <ul class="flex flex-col gap-3 border-t border-border pt-4 text-label-s font-medium text-ink">
                    <li class="flex gap-2.5"><x-site-calendar class="size-4 shrink-0 text-gulf-deep" aria-hidden="true" /><span>{{ LocalTime::format($reservation->pickup_at, 'D, M j · g:i A') }}<span class="block text-caption text-ink-secondary">Pickup</span></span></li>
                    <li class="flex gap-2.5"><x-site-calendar class="size-4 shrink-0 text-gulf-deep" aria-hidden="true" /><span>{{ LocalTime::format($reservation->return_at, 'D, M j · g:i A') }}<span class="block text-caption text-ink-secondary">Return · {{ $reservation->days }} {{ str('day')->plural($reservation->days) }}</span></span></li>
                    <li class="flex gap-2.5"><x-site-map-pin class="size-4 shrink-0 text-gulf-deep" aria-hidden="true" /><span>{{ $pickupWhere }}<span class="block text-caption text-ink-secondary">Pickup place</span></span></li>
                    <li class="flex gap-2.5"><x-site-map-pin class="size-4 shrink-0 text-gulf-deep" aria-hidden="true" /><span>{{ $returnWhere }}<span class="block text-caption text-ink-secondary">Return place</span></span></li>
                </ul>
                <dl class="flex flex-col gap-2.5 border-t border-border pt-4 text-body-s">
                    @foreach ($lines as $line)
                        <div class="flex justify-between gap-3"><dt class="text-ink-secondary">{{ $line['label'] }}</dt><dd class="font-medium tabular-nums text-ink">{{ Money::format((int) $line['amount_cents']) }}</dd></div>
                    @endforeach
                    <div class="flex justify-between gap-3"><dt class="text-ink-secondary">Taxes and fees</dt><dd class="font-medium tabular-nums text-ink">{{ Money::format($reservation->tax_cents) }}</dd></div>
                </dl>
                <div class="flex items-end justify-between border-t border-border pt-4">
                    <div><p class="text-h4 font-semibold text-ink">Total paid</p><p class="text-caption font-medium text-ink-secondary">Taxes and fees included</p></div>
                    <p class="text-[32px] font-semibold leading-9 tracking-[-0.03em] tabular-nums text-ink">{{ Money::format($reservation->total_cents) }}</p>
                </div>
                @if ($signed)
                    <x-site::button :href="$confirmationUrl" class="w-full">See your booking</x-site::button>
                @else
                    <x-site::button type="button" wire:click="sign" wire:loading.attr="disabled" class="w-full">Sign and finish</x-site::button>
                @endif
                <p class="flex items-center justify-center gap-1.5 text-caption font-medium text-ink-secondary"><x-site-lock class="size-3.5" aria-hidden="true" />Payments secured by Stripe</p>
            </div>
        </aside>
    </main>
</div>
