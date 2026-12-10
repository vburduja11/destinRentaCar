{{-- "Your trip" card (Figma 311:1422 right column): car, dates, places, price lines, total, continue. --}}
@php
    use App\Support\LocalTime;
    use App\Support\Money;
    [$from, $to] = [LocalTime::toUtc($pickupAt), LocalTime::toUtc($returnAt)];
    $placeTitle = fn ($code) => collect($places)->firstWhere('code', $code)['title'] ?? 'A spot you choose';
    $days = \App\Domain\Reservations\RentalDays::between($from, $to);
    $cta = ['vehicle' => 'Continue to extras', 'extras' => 'Continue to drivers', 'drivers' => 'Continue to review', 'review' => 'Continue to payment'][$step] ?? null;
@endphp
<div class="{{ $compact ? '' : 'rounded-[28px] bg-surface p-6 shadow-sm' }} flex flex-col gap-5 pb-2">
    @unless ($compact)
        <div class="flex items-center justify-between">
            <h2 class="text-h4 font-semibold text-ink">Your trip</h2>
            @if ($step !== 'vehicle')<button type="button" wire:click="edit('vehicle')" class="rounded-md text-label-s font-medium text-gulf-deep hover:underline">Edit</button>@endif
        </div>
    @endunless
    @if ($class)
        <div class="flex items-center gap-3">
            <span class="h-[60px] w-[84px] shrink-0 overflow-hidden rounded-xl bg-subtle">@if ($class->imageUrl())<img src="{{ $class->imageUrl() }}" alt="" width="84" height="60" class="size-full object-cover">@endif</span>
            <div class="min-w-0">
                <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">{{ $class->category->singular() }}</p>
                <p class="flex items-center gap-2 text-label-m font-medium text-ink">@if ($class->makeLogoUrl())<img src="{{ $class->makeLogoUrl() }}" alt="" width="30" height="14" class="h-3 w-auto">@endif{{ $class->displayName() }}</p>
            </div>
        </div>
    @else
        <p class="rounded-2xl bg-subtle px-4 py-3 text-body-s text-ink-secondary">Choose a car to see the full price.</p>
    @endif
    <ul class="flex flex-col gap-3 border-t border-border pt-4 text-label-s font-medium text-ink">
        <li class="flex gap-2.5"><x-site-calendar class="size-4 shrink-0 text-gulf-deep" aria-hidden="true" /><span>{{ LocalTime::format($from, 'D, M j · g:i A') }}<span class="block text-caption text-ink-secondary">Pickup</span></span></li>
        <li class="flex gap-2.5"><x-site-calendar class="size-4 shrink-0 text-gulf-deep" aria-hidden="true" /><span>{{ LocalTime::format($to, 'D, M j · g:i A') }}<span class="block text-caption text-ink-secondary">Return · {{ $days }} {{ str('day')->plural($days) }}</span></span></li>
        <li class="flex gap-2.5"><x-site-map-pin class="size-4 shrink-0 text-gulf-deep" aria-hidden="true" /><span>{{ $placeTitle($pickupPlace) }}<span class="block text-caption text-ink-secondary">Pickup place</span></span></li>
        <li class="flex gap-2.5"><x-site-map-pin class="size-4 shrink-0 text-gulf-deep" aria-hidden="true" /><span>{{ $returnPlace === $pickupPlace ? 'Same as pickup' : $placeTitle($returnPlace) }}<span class="block text-caption text-ink-secondary">Return place</span></span></li>
    </ul>
    @if ($quote)
        <dl class="flex flex-col gap-2.5 border-t border-border pt-4 text-body-s">
            @foreach ($quote->lines as $line)
                <div wire:key="line-{{ $line->kind }}-{{ $loop->index }}" class="drc-line-in flex justify-between gap-3">
                    <dt class="text-ink-secondary">@include('livewire.booking.parts.line-label')</dt>
                    <dd class="font-medium text-ink tabular-nums">{{ Money::format($line->amountCents) }}</dd>
                </div>
            @endforeach
            @if (collect($places)->firstWhere('code', $pickupPlace)['free'] ?? false)
                <div class="flex justify-between"><dt class="text-ink-secondary">Pickup · {{ $placeTitle($pickupPlace) }}</dt><dd class="font-medium text-ink">Free</dd></div>
            @endif
                @include('livewire.booking.parts.missing-lines')
        </dl>
        <div class="flex items-end justify-between border-t border-border pt-4">
            <div><p class="text-h4 font-semibold text-ink">Total</p><p class="text-caption font-medium text-ink-secondary">Taxes and fees included</p></div>
            @if ($total !== null)
                @include('livewire.booking.parts.odometer', ['cents' => $total, 'size' => 'text-[32px] leading-9'])
            @else
                <p class="text-label-m font-medium text-ink-secondary">To be confirmed</p>
            @endif
        </div>
        @unless ($bookable)
            <p class="drc-error flex gap-2 rounded-2xl bg-warning-bg px-3.5 py-3 text-body-s text-ink"><x-site-info class="mt-0.5 size-4 shrink-0 text-warning" aria-hidden="true" />{{ $this->notBookableMessage() }}</p>
        @endunless
    @endif
    @unless ($compact)
        @if ($step === 'payment')
        @elseif ($step === 'review')
            <x-site::button type="button" wire:click="pay" wire:loading.attr="disabled" class="w-full">{{ $cta }}</x-site::button>
        @elseif ($step !== 'vehicle' || $class)
            <x-site::button type="button" wire:click="next" wire:loading.attr="disabled" class="w-full">{{ $cta }}</x-site::button>
        @endif
        <p class="flex items-center justify-center gap-1.5 text-caption font-medium text-ink-secondary"><x-site-lock class="size-3.5" aria-hidden="true" />Payments secured by Stripe</p>
    @endunless
</div>
