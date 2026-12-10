{{-- Figma A02 "iPad · Counter — today" (379:1495). Large tap targets for the iPad. --}}
@php
    use App\Domain\Reservations\BookingStatus;
    use App\Filament\Pages\DriverApproval;
    use App\Filament\Pages\ReservationWorkspace;
    use App\Support\LocalTime;
    $counts = $this->counts();
    $cards = $this->cards();
    $tabs = ['pickups' => 'Pickups · '.$counts['pickups'], 'returns' => 'Returns · '.$counts['returns'], 'all' => 'All today · '.($counts['pickups'] + $counts['returns'])];
    $btn = 'inline-flex h-14 items-center justify-center rounded-full px-7 text-label-l font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold';
@endphp
<x-filament-panels::page>
    <div class="-mt-2 flex flex-wrap gap-2" role="tablist" aria-label="Today">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')"
                @class(['h-12 rounded-full px-5 text-label-l font-medium', 'bg-ink text-white' => $tab === $key, 'border-[1.5px] border-border bg-surface text-ink hover:bg-subtle' => $tab !== $key])>{{ $label }}</button>
        @endforeach
    </div>

    <ul class="flex flex-col gap-4">
        @forelse ($cards as $card)
            @php($r = $card['reservation'])
            @php($c = BookingStatus::checks($r))
            @php($main = $r->drivers()->whereIn('status', ['pending', 'needs_photo'])->first())
            <li wire:key="card-{{ $card['kind'] }}-{{ $r->id }}" class="drc-card flex flex-wrap items-center gap-6 px-6 py-6">
                <div class="w-28 shrink-0">
                    <p class="text-h4 font-semibold tabular-nums text-ink">{{ LocalTime::format($card['kind'] === 'pickup' ? $r->pickup_at : $r->return_at, 'g:i A') }}</p>
                    <p class="text-label-s text-ink-secondary">{{ $card['kind'] === 'pickup' ? 'Pickup' : ($r->return_at->isPast() ? 'Return · late' : 'Return') }}</p>
                </div>
                <div class="min-w-0 flex-1">
                    <a href="{{ ReservationWorkspace::getUrl(['number' => $r->number]) }}" class="text-h3 font-semibold text-ink hover:underline">{{ $r->customer?->name }}</a>
                    <p class="text-h5 text-ink-secondary">{{ $r->vehicleClass->displayName() }} · {{ ($card['kind'] === 'pickup' ? $r->pickup_address : $r->return_address) ? ($card['kind'] === 'pickup' ? 'Delivery' : 'Collection') : ($r->vehicle ? 'Unit '.$r->vehicle->unit_number : 'No car assigned yet') }}</p>
                    @if ($card['kind'] === 'pickup')
                        <div class="mt-2 flex flex-wrap gap-2">
                            <x-status-badge :tone="$c['paid'] ? 'success' : 'error'" :label="$c['paid'] ? 'Paid' : 'Awaiting payment'" />
                            <x-status-badge :tone="$c['license'] === 'ok' ? 'success' : 'warning'" :label="match ($c['license']) { 'ok' => 'License OK', 'review' => 'License to review', default => 'No license yet' }" />
                            <x-status-badge :tone="$c['signed'] ? 'success' : 'warning'" :label="$c['signed'] ? 'Signed' : 'Not signed'" />
                        </div>
                    @endif
                </div>
                @if ($card['kind'] === 'return')
                    <button type="button" wire:click="start({{ $r->id }}, 'return')" class="{{ $btn }} bg-ink text-white hover:bg-ink/90">Start return</button>
                @elseif (! $c['paid'])
                    <a href="{{ ReservationWorkspace::getUrl(['number' => $r->number, 'pay' => 1]) }}" class="{{ $btn }} bg-gulf text-ink hover:brightness-95">Take payment</a>
                @elseif ($c['license'] === 'review' && $main)
                    <a href="{{ DriverApproval::getUrl(['driver' => $main->id]) }}" class="{{ $btn }} border-[1.5px] border-border-strong bg-surface text-ink hover:bg-subtle">Check license</a>
                @else
                    <button type="button" wire:click="start({{ $r->id }}, 'pickup')" class="{{ $btn }} bg-ink text-white hover:bg-ink/90">Start pickup</button>
                @endif
            </li>
        @empty
            <li class="drc-card px-6 py-10 text-center text-admin-body text-ink-secondary">{{ $tab === 'returns' ? 'No returns due today.' : 'No pickups today.' }}</li>
        @endforelse
    </ul>
</x-filament-panels::page>
