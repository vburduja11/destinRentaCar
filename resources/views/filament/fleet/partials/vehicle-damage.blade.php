{{-- Each damage once (carried-over marks are skipped): where it was first found, and on which booking. --}}
@if ($damages->isEmpty())
    <x-drc.empty>No damage recorded for this car.</x-drc.empty>
@else
    <div class="drc-table">
        <div class="drc-table-head"><span class="flex-1">Part</span><span class="w-[110px]">Kind</span><span class="w-[150px]">Found</span><span class="w-[130px]">When</span><span class="w-[120px]">Booking</span></div>
        @foreach ($damages as $d)
            <div class="drc-table-row">
                <span class="flex-1 truncate font-medium">{{ $d->part ?? ucfirst($d->side) }}@if ($d->note) <span class="font-normal text-ink-secondary">· {{ $d->note }}</span>@endif</span>
                <span class="w-[110px] text-ink-secondary">{{ ucfirst($d->kind) }}</span>
                <span class="w-[150px] text-ink-secondary">{{ $d->inspection->kind === \App\Domain\Inspections\InspectionKind::Return ? 'New at return' : 'Found at pickup' }}</span>
                <span class="w-[130px] text-ink-secondary">{{ $d->inspection->completed_at ? \App\Support\LocalTime::format($d->inspection->completed_at, 'M j, Y') : '—' }}</span>
                <a href="{{ \App\Filament\Pages\ReservationWorkspace::getUrl(['number' => $d->inspection->reservation->number]) }}" class="w-[120px] font-semibold text-gulf-deep hover:underline">{{ $d->inspection->reservation->number }}</a>
            </div>
        @endforeach
    </div>
@endif
