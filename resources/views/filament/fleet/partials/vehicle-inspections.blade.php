{{-- Pickup and return inspections of this car, newest first. --}}
@if ($inspections->isEmpty())
    <x-drc.empty>No inspections for this car yet.</x-drc.empty>
@else
    <div class="drc-table">
        <div class="drc-table-head"><span class="w-[90px]">Type</span><span class="w-[150px]">When</span><span class="w-[120px]">Booking</span><span class="w-[110px] text-end">Miles</span><span class="w-[70px] text-center">Fuel</span><span class="flex-1">By</span><span class="w-[80px] text-end"></span></div>
        @foreach ($inspections as $i)
            <div class="drc-table-row">
                <span class="w-[90px] font-medium">{{ $i->kind->label() }}</span>
                <span class="w-[150px] text-ink-secondary">{{ $i->completed_at ? \App\Support\LocalTime::format($i->completed_at, 'M j, g:i A') : 'In progress' }}</span>
                <a href="{{ \App\Filament\Pages\ReservationWorkspace::getUrl(['number' => $i->reservation->number]) }}" class="w-[120px] font-semibold text-gulf-deep hover:underline">{{ $i->reservation->number }}</a>
                <span class="w-[110px] text-end tabular-nums">{{ $i->odometer !== null ? number_format($i->odometer).' mi' : '—' }}</span>
                <span class="w-[70px] text-center">{{ $i->fuel?->label() ?? '—' }}</span>
                <span class="flex-1 truncate text-ink-secondary">{{ $i->staff?->name ?? '—' }}</span>
                <a href="{{ $i->kind === \App\Domain\Inspections\InspectionKind::Return && $i->completed_at ? \App\Filament\Pages\ReturnCompare::getUrl(['inspection' => $i->id]) : \App\Filament\Pages\InspectionWizard::getUrl(['inspection' => $i->id]) }}" class="w-[80px] text-end font-semibold text-gulf-deep hover:underline">Open</a>
            </div>
        @endforeach
    </div>
@endif
