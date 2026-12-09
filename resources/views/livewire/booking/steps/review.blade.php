{{-- Step 5 · Review (Figma 315:2087): trip, drivers, extras, price breakdown, requirements, card authorization. --}}
@php
    use App\Support\LocalTime;
    use App\Support\Money;
    $placeTitle = fn ($code) => collect($places)->firstWhere('code', $code)['title'] ?? 'A spot you choose';
    $chosenExtras = $this->extras->filter(fn ($r) => $r['qty'] > 0);
    $card = 'flex flex-col gap-4 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6';
    $row = 'flex flex-col gap-0.5 border-t border-border pt-3 first:border-0 first:pt-0';
@endphp
<div class="flex flex-col gap-5">
    <div class="flex flex-col gap-1.5">
        <p class="hidden text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep lg:block">Step {{ $stepNumber }} of 8 · Review</p>
        <h1 class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[48px] lg:leading-[52px]">Check everything before you pay</h1>
    </div>

    <section class="{{ $card }}" aria-labelledby="r-trip">
        <div class="flex items-center justify-between"><h2 id="r-trip" class="text-h4 font-semibold text-ink">Trip</h2><button type="button" wire:click="edit('vehicle')" class="text-label-s font-medium text-gulf-deep hover:underline" aria-label="Edit trip">Edit</button></div>
        <dl class="flex flex-col gap-3 text-body-s">
            <div class="{{ $row }}"><dt class="text-caption font-medium text-ink-secondary">Vehicle</dt><dd class="font-medium text-ink">{{ $class?->displayName() }} · {{ $class?->category->singular() }}</dd></div>
            <div class="{{ $row }}"><dt class="text-caption font-medium text-ink-secondary">Pickup</dt><dd class="font-medium text-ink">{{ LocalTime::format(LocalTime::toUtc($pickupAt), 'D, M j · g:i A') }} · {{ $placeTitle($pickupPlace) }}</dd></div>
            <div class="{{ $row }}"><dt class="text-caption font-medium text-ink-secondary">Return</dt><dd class="font-medium text-ink">{{ LocalTime::format(LocalTime::toUtc($returnAt), 'D, M j · g:i A') }} · {{ $placeTitle($returnPlace) }}</dd></div>
        </dl>
    </section>

    <section class="{{ $card }}" aria-labelledby="r-drivers">
        <div class="flex items-center justify-between"><h2 id="r-drivers" class="text-h4 font-semibold text-ink">Drivers</h2><button type="button" wire:click="edit('drivers')" class="text-label-s font-medium text-gulf-deep hover:underline" aria-label="Edit drivers">Edit</button></div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><p class="text-caption font-medium text-ink-secondary">Main renter</p><p class="text-body-s font-medium text-ink">{{ $renter['name'] }} · {{ str($license['state'])->before(',') }} license</p></div>
            <span class="flex items-center gap-1.5 rounded-full bg-info-bg px-3 py-1 text-caption font-medium text-info"><x-site-info class="size-3.5" aria-hidden="true" />Waiting for staff check</span>
        </div>
        @if ($additionalDrivers > 0)<p class="text-body-s text-ink-secondary">Plus {{ $additionalDrivers }} additional {{ str('driver')->plural($additionalDrivers) }}, licenses shown at pickup.</p>@endif
    </section>

    @if ($chosenExtras->isNotEmpty())
        <section class="{{ $card }}" aria-labelledby="r-extras">
            <div class="flex items-center justify-between"><h2 id="r-extras" class="text-h4 font-semibold text-ink">Extras</h2><button type="button" wire:click="edit('extras')" class="text-label-s font-medium text-gulf-deep hover:underline" aria-label="Edit extras">Edit</button></div>
            <ul class="flex flex-col gap-3 text-body-s">
                @foreach ($chosenExtras as $r)<li class="{{ $row }}"><span class="text-caption font-medium text-ink-secondary">{{ $r['addon']->name }} × {{ $r['qty'] }}</span></li>@endforeach
            </ul>
        </section>
    @endif

    @if ($quote)
        <section class="{{ $card }}" aria-labelledby="r-price">
            <h2 id="r-price" class="text-h4 font-semibold text-ink">Price breakdown</h2>
            <dl class="flex flex-col gap-2.5 text-body-s">
                @foreach ($quote->lines as $line)
                    <div class="flex justify-between gap-3"><dt class="text-ink-secondary">@include('livewire.booking.parts.line-label')</dt><dd class="font-medium tabular-nums text-ink">{{ Money::format($line->amountCents) }}</dd></div>
                @endforeach
                @include('livewire.booking.parts.missing-lines')
            </dl>
            <div class="flex items-end justify-between border-t border-border pt-4">
                <p class="text-label-l font-semibold text-ink">Total · pay now</p>
                <p class="text-[28px] font-semibold leading-8 tracking-[-0.02em] text-ink">{{ $total !== null ? Money::format($total) : 'To be confirmed' }}</p>
            </div>
            <p class="text-caption font-medium text-ink-secondary">The security deposit is separate: a refundable hold placed on your card at pickup.</p>
        </section>
    @endif

    <section class="{{ $card }}" aria-labelledby="r-req">
        <div><h2 id="r-req" class="text-h4 font-semibold text-ink">Rental requirements</h2><p class="mt-1 text-caption font-medium text-ink-secondary">Short versions. The full <a href="{{ route('legal', 'terms') }}" target="_blank" class="underline underline-offset-2">rental terms</a> open in a new tab.</p></div>
        <ul class="flex flex-col">
            @foreach ($requirements as $faq)
                <li class="flex gap-3 border-t border-border py-3 first:border-0 first:pt-0">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-soft"><x-site-check class="size-4 text-gulf-deep" aria-hidden="true" /></span>
                    <span class="text-body-s"><span class="block font-medium text-ink">{{ $faq->question }}</span><span class="text-ink-secondary">{{ $faq->answer }}</span></span>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="{{ $card }}" aria-labelledby="r-card">
        <h2 id="r-card" class="text-h4 font-semibold text-ink">Card authorization</h2>
        <p class="text-body-s text-ink-secondary">We charge the full rental total now. Your card is saved securely by Stripe so we can place the security hold at pickup and charge agreed costs after return, such as fuel, tolls or damage.</p>
        @foreach (['terms' => 'I have read and accept the rental requirements and terms.', 'card' => 'I authorize '.$business->name().' to save my card for the deposit and after-return charges.', 'same' => 'I will bring the same license and the card I pay with to pickup.'] as $key => $text)
            <div>
                <label class="flex items-start gap-3 text-body-s text-ink"><input type="checkbox" wire:model="agree.{{ $key }}" class="mt-0.5 size-5 shrink-0 accent-ink" @error('agree.'.$key) aria-invalid="true" @enderror><span>{{ $text }}</span></label>
                @error('agree.'.$key)<p class="drc-error ml-8 mt-1 text-label-s font-medium text-error">{{ $message }}</p>@enderror
            </div>
        @endforeach
        @error('pay')<p class="drc-error flex gap-2 rounded-2xl bg-warning-bg px-4 py-3 text-body-s text-ink" role="alert"><x-site-info class="mt-0.5 size-4 shrink-0 text-warning" aria-hidden="true" />{{ $message }}</p>@enderror
    </section>
</div>
