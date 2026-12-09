@if ($costs->isEmpty())
    <x-drc.empty>No costs recorded for this car yet.</x-drc.empty>
@else
    <div class="drc-table">
        <div class="drc-table-head"><span class="w-[120px]">Date</span><span class="w-[130px]">Type</span><span class="flex-1">Vendor</span><span class="w-[120px] text-end">Amount</span></div>
        @foreach ($costs as $cost)
            <div class="drc-table-row">
                <span class="w-[120px]">{{ $cost->incurred_on->format('M j, Y') }}</span>
                <span class="w-[130px] text-ink-secondary">{{ $cost->type->label() }}</span>
                <span class="flex-1 truncate text-ink-secondary">{{ $cost->vendor ?? '—' }}@if ($cost->notes) · {{ $cost->notes }}@endif</span>
                <span class="w-[120px] text-end">{{ \App\Filament\Support\MoneyInput::format($cost->amount_cents) }}</span>
            </div>
        @endforeach
    </div>
@endif
