{{-- Inspections list: what to do today first (spec Admin §7). --}}
@php
    use App\Support\LocalTime;
    $todo = $this->todo();
    $recent = $this->recent();
@endphp
<x-filament-panels::page>
    <section class="drc-card overflow-hidden" aria-labelledby="todo-title">
        <h2 id="todo-title" class="px-5 pt-5 text-h4 font-semibold text-ink">To do today</h2>
        @if ($todo->isEmpty())
            <p class="px-5 pb-6 pt-2 text-admin-body text-ink-secondary">Nothing to inspect right now. Pickups and returns for today show up here.</p>
        @else
            <ul class="mt-3">
                @foreach ($todo as $row)
                    @php $r = $row['reservation']; @endphp
                    <li wire:key="todo-{{ $r->id }}-{{ $row['kind']->value }}" class="flex flex-wrap items-center gap-4 border-t border-border px-5 py-4">
                        <span @class(['flex size-11 shrink-0 items-center justify-center rounded-full', 'bg-brand-soft text-gulf-deep' => $row['kind']->value === 'pickup', 'bg-subtle text-ink' => $row['kind']->value === 'return'])>
                            <x-filament::icon icon="drc-car" class="size-5" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-admin-body font-medium text-ink">{{ $row['kind']->label() }} · {{ LocalTime::format($row['at'], 'g:i A') }}{{ $row['at']->isPast() && $row['kind']->value === 'return' ? ' · late' : '' }}</p>
                            <p class="text-label-s text-ink-secondary">#{{ $r->number }} · {{ $r->customer?->name }} · {{ $r->vehicle?->unit_number ?? $r->vehicleClass?->displayName() }}</p>
                        </div>
                        @if ($row['open'])
                            <x-status-badge tone="warning" :label="'Step '.$row['open']->step.' of 5'" />
                            <x-filament::button tag="a" :href="\App\Filament\Pages\InspectionWizard::getUrl(['inspection' => $row['open']->id])" size="lg" icon="drc-arrow-right" icon-position="after">Resume</x-filament::button>
                        @else
                            <x-filament::button size="lg" wire:click="start({{ $r->id }}, '{{ $row['kind']->value }}')" icon="drc-arrow-right" icon-position="after">Start</x-filament::button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="drc-card overflow-hidden" aria-labelledby="done-title">
        <h2 id="done-title" class="px-5 pt-5 text-h4 font-semibold text-ink">Done recently</h2>
        @if ($recent->isEmpty())
            <p class="px-5 pb-6 pt-2 text-admin-body text-ink-secondary">No inspections yet.</p>
        @else
            <table class="mt-3 w-full text-left">
                <thead class="bg-subtle">
                    <tr class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-ink-secondary">
                        <th scope="col" class="px-5 py-3">Booking</th><th scope="col" class="px-5 py-3">Type</th><th scope="col" class="px-5 py-3">Car</th>
                        <th scope="col" class="px-5 py-3">Done</th><th scope="col" class="px-5 py-3"><span class="sr-only">Open</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recent as $i)
                        <tr wire:key="done-{{ $i->id }}" class="border-t border-border text-admin-body">
                            <td class="px-5 py-3.5 font-medium text-ink"><x-booking-link :number="$i->reservation->number" /><span class="block text-label-s font-normal text-ink-secondary">{{ $i->reservation->customer?->name }}</span></td>
                            <td class="px-5 py-3.5 text-ink">{{ $i->kind->label() }}</td>
                            <td class="px-5 py-3.5 text-ink">{{ $i->vehicle?->unit_number }}</td>
                            <td class="px-5 py-3.5 text-ink-secondary">{{ LocalTime::format($i->completed_at, 'M j, g:i A') }}{{ $i->staff ? ' · '.$i->staff->name : '' }}</td>
                            <td class="px-5 py-3.5 text-right">
                                @if ($i->kind->value === 'return')
                                    <a href="{{ \App\Filament\Pages\ReturnCompare::getUrl(['inspection' => $i->id]) }}" class="text-label-m font-semibold text-gulf-deep hover:underline">Compare</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</x-filament-panels::page>
