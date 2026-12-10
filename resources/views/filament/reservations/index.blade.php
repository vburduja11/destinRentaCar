{{-- Figma A03 "Reservations" (380:1801). --}}
@php
    use App\Domain\Reservations\BookingStatus;
    use App\Filament\Pages\Reservations;
    $counts = $this->counts();
    $rows = $this->rows();
    $th = 'px-5 py-4 text-eyebrow font-semibold uppercase tracking-[0.12em] text-ink-secondary';
    $td = 'px-5 py-3 text-admin-body text-ink align-middle';
    $chip = 'h-9 w-auto max-w-52 shrink-0 rounded-full border-[1.5px] border-border-strong bg-surface ps-3.5 pe-8 text-label-s font-medium text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold';
    $toggle = 'inline-flex h-9 items-center rounded-full border-[1.5px] px-3.5 text-label-s font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold';
@endphp
<x-filament-panels::page>
    <div class="-mt-2 flex flex-wrap items-start justify-between gap-4">
        <div class="flex flex-wrap gap-1 rounded-full bg-subtle p-1" role="tablist" aria-label="Booking lists">
            @foreach (Reservations::TABS as $key => $label)
                @php($on = $tab === $key)
                <button type="button" role="tab" aria-selected="{{ $on ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')"
                    @class(['flex items-center gap-1.5 rounded-full px-4 py-2.5 text-label-m font-medium', 'bg-surface text-ink shadow-sm' => $on, 'text-ink-secondary hover:text-ink' => ! $on])>
                    {{ $label }}
                    @isset($counts[$key])
                        <span @class(['rounded-full px-[7px] py-px text-caption font-medium', 'bg-brand-soft text-gulf-deep' => $on, 'bg-surface text-ink-muted' => ! $on])>{{ $counts[$key] }}</span>
                    @endisset
                </button>
            @endforeach
        </div>
        <button type="button" wire:click="exportCsv" class="inline-flex h-12 items-center rounded-full border-[1.5px] border-border-strong bg-surface px-6 text-label-l font-semibold text-ink hover:bg-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold">Export CSV</button>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <label class="sr-only" for="f-search">Search these bookings</label>
        <input id="f-search" type="search" wire:model.live.debounce.300ms="search" placeholder="Booking #, name, email, phone"
            class="h-9 w-52 rounded-full border-[1.5px] border-border-strong bg-surface px-3.5 text-label-s text-ink placeholder:text-ink-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold">
        <label class="sr-only" for="f-place">Place</label>
        <select id="f-place" wire:model.live="place" class="{{ $chip }}">
            <option value="">Place: any</option>
            @foreach ($this->places() as $id => $name)<option value="{{ $id }}">Place: {{ $name }}</option>@endforeach
        </select>
        <label class="sr-only" for="f-class">Class</label>
        <select id="f-class" wire:model.live="vehicleClass" class="{{ $chip }}">
            <option value="">Class: any</option>
            @foreach ($this->classes() as $id => $name)<option value="{{ $id }}">Class: {{ $name }}</option>@endforeach
        </select>
        <label class="sr-only" for="f-source">Source</label>
        <select id="f-source" wire:model.live="source" class="{{ $chip }}">
            <option value="">Source: any</option>
            @foreach (Reservations::SOURCES as $id => $name)<option value="{{ $id }}">Source: {{ $name }}</option>@endforeach
        </select>
        <button type="button" wire:click="$toggle('awaitingPayment')" aria-pressed="{{ $awaitingPayment ? 'true' : 'false' }}"
            @class([$toggle, 'border-gulf bg-brand-soft text-gulf-deep' => $awaitingPayment, 'border-border-strong bg-surface text-ink' => ! $awaitingPayment])>Awaiting payment</button>
        <button type="button" wire:click="$toggle('licenseReview')" aria-pressed="{{ $licenseReview ? 'true' : 'false' }}"
            @class([$toggle, 'border-gulf bg-brand-soft text-gulf-deep' => $licenseReview, 'border-border-strong bg-surface text-ink' => ! $licenseReview])>License to review</button>
        <p class="ms-auto text-label-s text-ink-secondary" aria-live="polite">Showing {{ $rows->count() }} of {{ $this->total() }} · Central Time</p>
    </div>

    <section class="drc-card overflow-x-auto" aria-label="Bookings">
        @if ($rows->isEmpty())
            <p class="px-5 py-10 text-center text-admin-body text-ink-secondary">No bookings here.</p>
        @else
            <table class="w-full min-w-[960px] text-left">
                <thead class="bg-subtle"><tr>
                    <th scope="col" class="{{ $th }}">Booking</th><th scope="col" class="{{ $th }}">Customer</th><th scope="col" class="{{ $th }}">Car</th>
                    <th scope="col" class="{{ $th }}">Dates</th><th scope="col" class="{{ $th }}">Place</th><th scope="col" class="{{ $th }}">Status</th><th scope="col" class="{{ $th }}">To pay</th>
                </tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        @php($status = BookingStatus::for($r))
                        @php($owed = max(0, $r->balanceCents()))
                        @php($url = App\Filament\Pages\ReservationWorkspace::getUrl(['number' => $r->number]))
                        <tr wire:key="r-{{ $r->id }}" class="relative border-t border-border hover:bg-subtle/60">
                            <td class="{{ $td }}">
                                <a href="{{ $url }}" class="font-medium text-ink after:absolute after:inset-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold">#{{ $r->number }}</a>
                                <span class="block text-label-s text-ink-secondary">{{ Reservations::SOURCES[$r->source] ?? $r->source }}</span>
                            </td>
                            <td class="{{ $td }}">{{ $r->customer?->name }}</td>
                            <td class="{{ $td }} max-w-56">{{ Reservations::carLabel($r) }}</td>
                            <td class="{{ $td }} whitespace-nowrap">{{ Reservations::dates($r) }}</td>
                            <td class="{{ $td }}">{{ Reservations::placeLabel($r) }}</td>
                            <td class="{{ $td }}"><x-status-badge :tone="$status->tone" :label="$status->label" /></td>
                            <td @class([$td, 'tabular-nums', 'font-medium text-error' => $owed > 0])>{{ App\Support\Money::format($owed) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</x-filament-panels::page>
