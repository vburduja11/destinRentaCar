@php($place = $getRecord())
@php($fee = $place->deliveryFeeCents())
<div class="flex flex-wrap items-center gap-2 px-3 py-2">
    <span class="text-label-m text-ink">{{ $fee === 0 ? 'Free' : ($fee !== null ? \App\Filament\Support\MoneyInput::format($fee) : $place->fee_type->label()) }}</span>
    @if ($label = $place->feeStatusLabel())
        <x-policy-label :variant="$label" />
    @endif
</div>
