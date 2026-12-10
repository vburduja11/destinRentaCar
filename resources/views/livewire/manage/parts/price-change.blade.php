{{-- "Price change" / "To pay now" card (Figma 03 and 05): was, now, tax, and the one button that pays and saves. --}}
@php
    use App\Support\Money;
    $diff = $quote?->difference();
    $lines = collect($quote?->quote->lines ?? []);
    $tax = $lines->firstWhere('kind', 'tax');
@endphp
<section class="flex flex-col gap-4 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6" aria-labelledby="price-change" x-data="changeAuth(@js($this->stripeKey()))" @change-needs-auth.window="start($event.detail)">
    <h2 id="price-change" class="text-h4 font-semibold text-ink">{{ $title ?? 'Price change' }}</h2>
    @if ($quote === null)
        <p class="text-body-s text-ink-secondary">{{ $empty }}</p>
    @else
        <dl class="flex flex-col gap-2.5 text-body-s">
            @foreach ($rows as [$label, $cents])
                <div class="flex justify-between gap-3"><dt class="text-ink-secondary">{{ $label }}</dt><dd class="font-medium tabular-nums text-ink">{{ Money::format($cents) }}</dd></div>
            @endforeach
            @if ($tax)
                <div class="flex justify-between gap-3"><dt class="text-ink-secondary">{{ $tax->label }} on the new total</dt><dd class="font-medium tabular-nums text-ink">{{ Money::format($tax->amountCents) }}</dd></div>
            @endif
        </dl>
        <div class="flex items-end justify-between gap-3 border-t border-border pt-4">
            <p class="text-label-l font-semibold text-ink">{{ $diff < 0 ? 'Back to your card' : 'To pay now' }}</p>
            <p class="text-[32px] font-semibold leading-9 tracking-[-0.02em] tabular-nums text-ink" aria-live="polite">{{ Money::format(abs($diff)) }}</p>
        </div>
    @endif
    @if ($quote !== null && ! $quote->ok())
        <p class="rounded-2xl bg-error-bg px-4 py-3 text-label-s font-medium text-error" role="alert">{{ $quote->problems[0] }}</p>
    @endif
    @error('change')<p class="drc-error rounded-2xl bg-error-bg px-4 py-3 text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
    @php
        $ok = $quote !== null && $quote->ok();
        $label = match (true) {
            ! $instant => 'Send request',
            $quote === null || $diff === 0 => $saveLabel ?? 'Save changes',
            $diff > 0 => 'Pay '.Money::format($diff).' and confirm',
            default => 'Confirm and get '.Money::format(-$diff).' back',
        };
    @endphp
    <x-site::button wire:click="save" wire:loading.attr="disabled" :disabled="! $ok" class="w-full disabled:cursor-not-allowed disabled:opacity-40">
        <span wire:loading.remove wire:target="save">{{ $label }}</span><span wire:loading wire:target="save">Working…</span>
    </x-site::button>
    @if ($instant && $card)
        <p class="text-caption text-ink-secondary">{{ $diff !== null && $diff < 0 ? 'Refunded to '.$card->label().'. Refunds usually reach your card in 5 to 10 business days.' : 'Charged to '.$card->label().', the card you booked with.' }}</p>
    @elseif (! $instant)
        <p class="text-caption text-ink-secondary">Our team confirms changes by email. Nothing is charged until then.</p>
    @endif
</section>
