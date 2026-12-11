{{-- Fleet & customers › Customers. --}}
@php
    use App\Filament\Pages\CustomerProfile;
    use App\Support\LocalTime;
    $rows = $this->rows();
    $th = 'px-5 py-4 text-eyebrow font-semibold uppercase tracking-[0.12em] text-ink-secondary';
    $td = 'px-5 py-3 text-admin-body text-ink';
@endphp
<x-filament-panels::page>
    <div class="flex items-center gap-3">
        <label for="c-search" class="sr-only">Search customers</label>
        <input id="c-search" type="search" wire:model.live.debounce.300ms="search" placeholder="Name, email or phone"
            class="h-11 w-80 rounded-full border-[1.5px] border-border-strong bg-surface px-4 text-label-m text-ink placeholder:text-ink-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold">
        <p class="ms-auto text-label-s text-ink-secondary" aria-live="polite">{{ $rows->count() }} {{ str('customer')->plural($rows->count()) }}</p>
    </div>
    <section class="drc-card overflow-x-auto" aria-label="Customers">
        @if ($rows->isEmpty())
            <p class="px-5 py-10 text-center text-admin-body text-ink-secondary">No customers found.</p>
        @else
            <table class="w-full min-w-[720px] text-left">
                <thead class="bg-subtle"><tr>
                    <th scope="col" class="{{ $th }}">Customer</th><th scope="col" class="{{ $th }}">Email</th><th scope="col" class="{{ $th }}">Phone</th>
                    <th scope="col" class="{{ $th }}">Trips</th><th scope="col" class="{{ $th }}">Latest trip</th>
                </tr></thead>
                <tbody>
                    @foreach ($rows as $c)
                        <tr wire:key="c-{{ $c->id }}" class="relative border-t border-border hover:bg-subtle/60">
                            <td class="{{ $td }}"><a href="{{ CustomerProfile::getUrl(['customer' => $c->id]) }}" class="font-medium after:absolute after:inset-0 focus-visible:outline-2 focus-visible:outline-gold">{{ $c->name }}</a>@if ($c->blocked_at) <x-status-badge tone="error" label="Blocked" class="ml-2" />@endif</td>
                            <td class="{{ $td }} text-ink-secondary">{{ $c->email }}</td>
                            <td class="{{ $td }} text-ink-secondary">{{ $c->phone ? $c->phoneDisplay() : '—' }}</td>
                            <td class="{{ $td }} tabular-nums">{{ $c->reservations_count }}</td>
                            <td class="{{ $td }} text-ink-secondary">{{ $c->reservations_max_pickup_at ? LocalTime::format(\Illuminate\Support\Carbon::parse($c->reservations_max_pickup_at), 'M j, Y') : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</x-filament-panels::page>
