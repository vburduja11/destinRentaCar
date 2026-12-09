{{-- Figma A11 Extras & equipment (396:4135). --}}
@php($extras = $this->extras())
@php($current = $this->current())
<x-filament-panels::page>
    <ul class="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-4" role="list">
        @foreach ($extras as $extra)
            <li>
                <{{ $this->canManage() ? 'a href='.\App\Filament\Resources\Addons\AddonResource::getUrl('edit', ['record' => $extra]) : 'div' }}
                    class="drc-card flex h-full flex-col gap-2.5 p-[18px]">
                    <span class="flex items-center gap-2.5">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-[14px] bg-brand-soft">
                            <x-filament::icon :icon="'drc-'.($extra->icon ?? 'extras')" class="size-[22px]" />
                        </span>
                        <span class="min-w-0 flex-1 text-h4 font-semibold text-ink">{{ $extra->name }}</span>
                    </span>
                    @if ($extra->tracks_units)
                        <span class="flex flex-wrap gap-1.5">
                            <x-status-badge tone="accent" label="0 in use" />
                            <x-status-badge tone="success" :label="$extra->available_count.' available'" />
                        </span>
                    @endif
                    <span class="flex flex-wrap items-center gap-x-2 gap-y-1.5">
                        @if ($line = $extra->priceLine())
                            <span class="text-label-m font-medium text-ink">{{ $line }}</span>
                        @endif
                        @unless ($extra->priceIsConfirmed())
                            <x-policy-label variant="price_tbc" />
                        @endunless
                    </span>
                </{{ $this->canManage() ? 'a' : 'div' }}>
            </li>
        @endforeach
    </ul>

    @if ($current)
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="flex-1 text-h4 font-semibold text-ink">{{ $current->name }} units</h2>
            <div class="flex flex-wrap gap-1 rounded-full bg-subtle p-1" role="tablist" aria-label="Choose an extra">
                @foreach ($extras as $extra)
                    @php($on = $extra->is($current))
                    <button type="button" role="tab" aria-selected="{{ $on ? 'true' : 'false' }}" wire:click="selectAddon({{ $extra->id }})"
                        @class(['flex items-center gap-1.5 rounded-full px-4 py-2.5 text-label-m font-medium', 'bg-surface text-ink shadow-sm' => $on, 'text-ink-secondary hover:text-ink' => ! $on])>
                        {{ $extra->name }}
                        <span @class(['rounded-full px-[7px] py-px text-caption font-medium', 'bg-brand-soft text-gulf-deep' => $on, 'bg-surface text-ink-muted' => ! $on])>{{ $extra->units_count }}</span>
                    </button>
                @endforeach
            </div>
            @if ($this->canManage()){{ $this->addUnitAction }}@endif
        </div>

        @php($units = $current->units)
        @if ($units->isEmpty())
            <x-drc.empty>No {{ strtolower($current->name) }} units yet.</x-drc.empty>
        @else
            <div class="drc-table" role="table" aria-label="{{ $current->name }} units">
                <div class="drc-table-head" role="row">
                    <span class="w-[140px]" role="columnheader">Unit</span><span class="flex-1" role="columnheader">Type</span>
                    <span class="w-[160px]" role="columnheader">Status</span><span class="w-[150px]" role="columnheader">Seat expiry</span>
                    <span class="w-[160px]" role="columnheader">Booking</span>
                    @if ($this->canManage())<span class="w-[60px]"></span>@endif
                </div>
                @foreach ($units as $unit)
                    <div class="drc-table-row" role="row">
                        <span class="w-[140px]" role="cell">{{ $unit->label }}</span>
                        <span class="flex-1 text-ink-secondary" role="cell">{{ $unit->kind ?? '—' }}</span>
                        <span class="w-[160px]" role="cell"><x-status-badge :tone="$unit->status->tone()" :label="$unit->status->label()" /></span>
                        <span @class(['w-[150px]', 'text-error' => $unit->isExpired(), 'text-ink-secondary' => ! $unit->isExpired()]) role="cell">
                            {{ $unit->expires_on ? ($unit->isExpired() ? 'Expired' : $unit->expires_on->format('M Y')) : '—' }}
                        </span>
                        <span class="w-[160px] text-ink-muted" role="cell">—</span>
                        @if ($this->canManage())<span class="w-[60px] text-end" role="cell">{{ ($this->editUnitAction)(['unit' => $unit->id]) }}</span>@endif
                    </div>
                @endforeach
            </div>
        @endif
    @endif
</x-filament-panels::page>
