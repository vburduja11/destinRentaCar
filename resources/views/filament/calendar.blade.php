{{-- Figma A06 "Calendar — week" (387:2545). Drag-and-drop, with a pick-then-"Move here" way that needs no dragging (WCAG 2.5.7). --}}
@php
    use App\Filament\Pages\Calendar;
    use App\Filament\Pages\ReservationWorkspace;
    use App\Support\LocalTime;
    $cols = $this->columns();
    $bookings = $this->bookings();
    $vehicles = $this->vehicles();
    $today = LocalTime::now()->format('Y-m-d');
    $canEdit = auth()->user()?->can('reservations.edit');
    $styles = [
        'booked' => 'border-l-[3px] border-gulf-deep bg-brand-soft text-ink',
        'out' => 'border-[1.5px] border-gulf-deep bg-surface text-ink',
        'awaiting' => 'border-l-[3px] border-error bg-error-bg text-ink',
        'license' => 'border-l-[3px] border-warning bg-warning-bg text-ink',
        'done' => 'border-l-[3px] border-border-strong bg-subtle text-ink-secondary',
    ];
    $suffix = fn ($r, $style) => match ($style) { 'out' => 'out', 'awaiting' => 'not paid', default => '#'.preg_replace('/^DRC-/', '', $r->number) };
    $lanes = $vehicles->map(fn ($v) => ['vehicle' => $v, 'items' => $bookings->where('vehicle_id', $v->id)]);
    $unassigned = $bookings->whereNull('vehicle_id')->groupBy('vehicle_class_id');
@endphp
<x-filament-panels::page>
    <div x-data="{ picked: null, pickedClass: null, dragging: null }" class="flex flex-col gap-5">
        <div class="-mt-2 flex flex-wrap items-center justify-between gap-4">
            <ul class="flex flex-wrap items-center gap-4 text-label-s text-ink-secondary" aria-label="Legend">
                <li class="flex items-center gap-1.5"><span class="size-4 rounded border-[1.5px] border-gulf-deep bg-brand-soft"></span>Booked</li>
                <li class="flex items-center gap-1.5"><span class="size-4 rounded border-[1.5px] border-gulf-deep bg-surface"></span>Out now</li>
                <li class="flex items-center gap-1.5"><span class="size-4 rounded border-[1.5px] border-error bg-error-bg"></span>Awaiting payment</li>
                <li class="flex items-center gap-1.5"><span class="size-4 rounded border-[1.5px] border-warning bg-warning-bg"></span>License to review</li>
                <li class="flex items-center gap-1.5"><span class="size-4 rounded border-[1.5px] border-dashed border-border-strong bg-subtle"></span>Maintenance</li>
            </ul>
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex gap-1 rounded-full bg-subtle p-1" role="tablist" aria-label="Range">
                    @foreach (Calendar::VIEWS as $key => $label)
                        <button type="button" role="tab" aria-selected="{{ $span === $key ? 'true' : 'false' }}" wire:click="setView('{{ $key }}')"
                            @class(['rounded-full px-4 py-2 text-label-m font-medium', 'bg-surface text-ink shadow-sm' => $span === $key, 'text-ink-secondary hover:text-ink' => $span !== $key])>{{ $label }}</button>
                    @endforeach
                </div>
                <button type="button" wire:click="shift(-1)" class="drc-icon-btn" aria-label="Earlier"><x-filament::icon icon="drc-chevron-left" class="size-5" /></button>
                <button type="button" wire:click="shift(1)" class="drc-icon-btn" aria-label="Later"><x-filament::icon icon="drc-chevron-right" class="size-5" /></button>
                <p class="text-h4 font-semibold text-ink" aria-live="polite">{{ $this->rangeLabel() }}</p>
            </div>
        </div>

        <p x-show="picked" x-cloak class="rounded-2xl bg-ink px-4 py-3 text-label-m text-white" role="status">Booking picked. Choose “Move here” on a free car of the same class, or press Escape.</p>

        <section class="drc-card overflow-x-auto" aria-label="Cars and bookings" x-on:keydown.escape.window="picked = null">
            <div class="min-w-[960px]">
                <div class="grid grid-cols-[200px_minmax(0,1fr)] border-b border-border bg-subtle">
                    <div class="px-4 py-3 text-eyebrow font-semibold uppercase tracking-[0.12em] text-ink-secondary">Car</div>
                    <div class="grid" style="grid-template-columns: repeat({{ count($cols) }}, minmax(0, 1fr))">
                        @foreach ($cols as $d)
                            <div @class(['py-3 text-center text-label-m', 'bg-brand-soft font-medium text-gulf-deep' => $d->format('Y-m-d') === $today, 'text-ink-secondary' => $d->format('Y-m-d') !== $today])>
                                {{ count($cols) > 14 ? $d->format('j') : $d->format('D j') }}{{ $d->format('Y-m-d') === $today && count($cols) <= 14 ? ' · today' : '' }}
                            </div>
                        @endforeach
                    </div>
                </div>

                @php($rows = [])
                @foreach ($unassigned as $classId => $items)
                    @php($rows[] = ['label' => 'Not assigned yet', 'sub' => $items->first()->vehicleClass->name, 'vehicle' => null, 'class' => $classId, 'items' => $items, 'maintenance' => false])
                @endforeach
                @foreach ($lanes as $lane)
                    @php($rows[] = ['label' => 'Unit '.$lane['vehicle']->unit_number, 'sub' => $lane['vehicle']->vehicleClass->name, 'vehicle' => $lane['vehicle'], 'class' => $lane['vehicle']->vehicle_class_id, 'items' => $lane['items'], 'maintenance' => in_array($lane['vehicle']->status->value, ['maintenance', 'out_of_service'], true)])
                @endforeach

                @forelse ($rows as $row)
                    @php($v = $row['vehicle'])
                    <div wire:key="row-{{ $v?->id ?? 'u'.$row['class'] }}" class="grid grid-cols-[200px_minmax(0,1fr)] border-b border-border last:border-0"
                        @if ($v && $canEdit && ! $row['maintenance'])
                            x-on:dragover.prevent="if (dragging && dragging.cls === {{ $row['class'] }}) $event.dataTransfer.dropEffect = 'move'"
                            x-on:drop.prevent="if (dragging && dragging.cls === {{ $row['class'] }}) $wire.move(dragging.id, {{ $v->id }}); dragging = null"
                        @endif>
                        <div class="flex items-center justify-between gap-2 px-4 py-3">
                            <div class="min-w-0">
                                <p class="text-admin-body font-medium text-ink">{{ $row['label'] }}</p>
                                <p class="truncate text-label-s text-ink-secondary">{{ $row['sub'] }}</p>
                            </div>
                            @if ($v && $canEdit && ! $row['maintenance'])
                                <button type="button" x-show="picked && pickedClass === {{ $row['class'] }}" x-cloak x-on:click="$wire.move(picked, {{ $v->id }}); picked = null"
                                    class="shrink-0 rounded-full bg-ink px-3 py-1.5 text-label-s font-medium text-white">Move here</button>
                            @endif
                        </div>
                        <div class="relative min-h-[58px]">
                            <div class="absolute inset-0 grid" style="grid-template-columns: repeat({{ count($cols) }}, minmax(0, 1fr))" aria-hidden="true">
                                @foreach ($cols as $d)<div @class(['border-l border-border', 'bg-brand-soft/40' => $d->format('Y-m-d') === $today])></div>@endforeach
                            </div>
                            @if ($row['maintenance'])
                                <div class="absolute inset-y-2 left-1 right-1 flex items-center rounded-xl border-[1.5px] border-dashed border-border-strong bg-subtle px-3 text-label-m text-ink-secondary">{{ $v->status->label() }}</div>
                            @endif
                            @foreach ($row['items'] as $r)
                                @php($p = $this->place($r))
                                @php($style = $this->style($r))
                                @php($movable = $canEdit && in_array($r->status->value, ['pending_payment', 'confirmed'], true))
                                <a href="{{ ReservationWorkspace::getUrl(['number' => $r->number]) }}" wire:key="bar-{{ $r->id }}"
                                    @if ($movable) draggable="true" x-on:dragstart="dragging = { id: {{ $r->id }}, cls: {{ $r->vehicle_class_id }} }" x-on:dragend="dragging = null" @endif
                                    class="absolute inset-y-2 flex items-center overflow-hidden rounded-xl px-3 text-label-m focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold {{ $styles[$style] }} {{ $p['cutStart'] ? 'rounded-l-none border-l-0' : '' }}"
                                    style="left: {{ $p['left'] }}%; width: {{ $p['width'] }}%"
                                    title="#{{ $r->number }} · {{ $r->customer?->name }} · {{ LocalTime::format($r->pickup_at, 'M j g:i A') }} → {{ LocalTime::format($r->return_at, 'M j g:i A') }}">
                                    <span class="truncate">{{ $r->customer?->name }} · {{ $suffix($r, $style) }}</span>
                                </a>
                                @if ($movable && $p['width'] > 6)
                                    <button type="button" class="absolute top-1/2 flex size-7 -translate-y-1/2 items-center justify-center rounded-full bg-surface/90 text-ink shadow-sm hover:bg-surface focus-visible:outline-2 focus-visible:outline-gold"
                                        style="left: calc({{ $p['left'] + $p['width'] }}% - 34px)" aria-label="Move #{{ $r->number }} to another car" title="Move to another car"
                                        x-on:click="picked = {{ $r->id }}; pickedClass = {{ $r->vehicle_class_id }}"><x-filament::icon icon="drc-arrow-right-ink" class="size-4" /></button>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @empty
                    <p class="px-5 py-10 text-center text-admin-body text-ink-secondary">No cars yet. Add them under Fleet.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-filament-panels::page>
