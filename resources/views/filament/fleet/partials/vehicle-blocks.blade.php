@if ($blocks->isEmpty())
    <x-drc.empty>This car has no blocked dates.</x-drc.empty>
@else
    <div class="drc-table">
        <div class="drc-table-head"><span class="flex-1">Reason</span><span class="w-[220px]">From</span><span class="w-[220px]">Until</span><span class="w-[140px]">By</span></div>
        @foreach ($blocks as $block)
            <div class="drc-table-row">
                <span class="flex-1">{{ $block->reason }}</span>
                <span class="w-[220px] text-ink-secondary">{{ \App\Support\LocalTime::format($block->starts_at) }}</span>
                <span class="w-[220px] text-ink-secondary">{{ \App\Support\LocalTime::format($block->ends_at) }}</span>
                <span class="w-[140px] truncate text-ink-secondary">{{ $block->creator?->name ?? '—' }}</span>
            </div>
        @endforeach
    </div>
@endif
