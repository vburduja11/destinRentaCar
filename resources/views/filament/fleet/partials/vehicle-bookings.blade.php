{{-- Every booking this car went out on (or is given to), newest first; each opens its booking. --}}
@if ($bookings->isEmpty())
    <x-drc.empty>No bookings for this car yet.</x-drc.empty>
@else
    <div class="drc-table">
        <div class="drc-table-head"><span class="w-[120px]">Booking</span><span class="flex-1">Customer</span><span class="w-[260px]">Dates</span><span class="w-[140px]">Status</span><span class="w-[110px] text-end">Total</span></div>
        @foreach ($bookings as $r)
            <div class="drc-table-row">
                <a href="{{ \App\Filament\Pages\ReservationWorkspace::getUrl(['number' => $r->number]) }}" class="w-[120px] font-semibold text-gulf-deep hover:underline">{{ $r->number }}</a>
                <span class="flex-1 truncate">{{ $r->customer?->name ?? '—' }}</span>
                <span class="w-[260px] text-ink-secondary">{{ \App\Support\LocalTime::format($r->pickup_at, 'M j, g:i A') }} → {{ \App\Support\LocalTime::format($r->return_at, 'M j, g:i A') }} · {{ $r->days }} {{ str('day')->plural($r->days) }}</span>
                <span class="w-[140px] text-ink-secondary">{{ $r->status->label() }}</span>
                <span class="w-[110px] text-end tabular-nums">{{ \App\Support\Money::format((int) $r->total_cents) }}</span>
            </div>
        @endforeach
    </div>
@endif
