{{-- Figma A05 "Customer" card. Only the last 4 of personal numbers are shown elsewhere; here just contact details. --}}
@php
    use App\Domain\Drivers\DriverStatus;
    $c = $r->customer;
    $main = $r->drivers()->wherePivot('role', 'main')->first() ?? $r->drivers()->first();
    $row = 'grid grid-cols-[110px_minmax(0,1fr)] items-center gap-3 border-b border-border py-3 last:border-0 text-admin-body';
@endphp
<section class="drc-card p-5 lg:p-6" aria-labelledby="cust">
    <div class="mb-2 flex items-center justify-between">
        <h2 id="cust" class="text-h4 font-semibold text-ink">Customer</h2>
        @if ($c)<a href="{{ App\Filament\Pages\CustomerProfile::getUrl(['customer' => $c->id]) }}" class="text-label-m font-medium text-gulf-deep hover:underline">Open</a>@endif
    </div>
    <dl>
        <div class="{{ $row }}"><dt class="text-ink-secondary">Name</dt><dd>{{ $c?->name }}</dd></div>
        <div class="{{ $row }}"><dt class="text-ink-secondary">Email</dt><dd class="truncate">{{ $c?->email }}</dd></div>
        <div class="{{ $row }}"><dt class="text-ink-secondary">Phone</dt><dd>@if ($c?->phone)<a href="tel:{{ $c->phoneTel() }}" class="hover:underline">{{ $c->phoneDisplay() }}</a>@else—@endif</dd></div>
        <div class="{{ $row }}"><dt class="text-ink-secondary">License</dt><dd>
            @if ($main === null)
                <x-status-badge tone="neutral" label="Not sent yet" />
            @else
                <x-status-badge :tone="match ($main->status) { DriverStatus::Approved => 'success', DriverStatus::Rejected => 'error', default => 'warning' }" :label="$main->status->label()" />
            @endif
        </dd></div>
        @php
            // fix/input-validation: names that differ are flagged for a person to look at, never blocked.
            $labels = ['card_name' => 'Card in another name', 'license_name' => 'License in another name', 'insured_name' => 'Policy in another name', 'license_expired' => 'License ends before the trip', 'insurance_expired' => 'Insurance ends before the trip'];
            $flags = collect($r->review_flags ?? [])->merge($r->drivers->flatMap(fn ($d) => $d->review_flags ?? []))->unique()->map(fn ($f) => $labels[$f] ?? null)->filter();
        @endphp
        @if ($flags->isNotEmpty())
            <div class="{{ $row }}"><dt class="text-ink-secondary">To check</dt><dd class="flex flex-wrap gap-1.5">@foreach ($flags as $flag)<x-status-badge tone="warning" :label="$flag" />@endforeach</dd></div>
        @endif
    </dl>
</section>
