{{-- Figma A10b "Customer profile" (395:4044). --}}
@php
    use App\Domain\Drivers\DriverStatus;
    use App\Domain\Reservations\BookingStatus;
    use App\Filament\Pages\Customers;
    use App\Filament\Pages\ReservationWorkspace;
    use App\Support\LocalTime;
    use App\Support\Money;
    $c = $this->customer();
    $trips = $this->trips();
    $driver = $this->driver();
    $awaiting = $this->awaitingCents();
    $initials = collect(explode(' ', $c->name))->filter()->map(fn ($p) => mb_substr($p, 0, 1))->only([0, count(explode(' ', $c->name)) - 1])->join('');
    $row = 'grid grid-cols-[140px_minmax(0,1fr)] items-center gap-3 border-b border-border py-3 last:border-0 text-admin-body';
    $stat = 'flex flex-col gap-1 rounded-[20px] px-5 py-4';
@endphp
<x-filament-panels::page>
    <div class="-mt-4 flex flex-col gap-3">
        <a href="{{ Customers::getUrl() }}" class="inline-flex w-fit items-center gap-1 text-label-m font-medium text-gulf-deep hover:underline"><x-filament::icon icon="drc-chevron-left" class="size-4" />Customers</a>
        <div class="flex flex-wrap items-center gap-4">
            <span class="flex size-16 items-center justify-center rounded-full bg-brand-soft text-h4 font-semibold text-gulf-deep" aria-hidden="true">{{ strtoupper($initials) }}</span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="text-[32px] font-semibold leading-10 tracking-[-0.02em] text-ink">{{ $c->name }}</h1>
                    @if ($c->isBlocked())<x-status-badge tone="error" label="Blocked" />@endif
                </div>
                <p class="text-h5 text-ink-secondary">Customer since {{ LocalTime::format($c->created_at, 'Y') }} · {{ $trips->count() }} {{ str('trip')->plural($trips->count()) }} · {{ $c->email }}{{ $c->phone ? ' · '.$c->phoneDisplay() : '' }}</p>
            </div>
        </div>
    </div>

    {{-- Block / unblock (QA item 14): Owner and Manager, with a reason. --}}
    @if ($c->isBlocked())
        <section class="drc-card flex flex-wrap items-center justify-between gap-4 border-l-4 border-error px-5 py-4" aria-labelledby="blocked-h">
            <div class="flex flex-col gap-1">
                <h2 id="blocked-h" class="text-admin-body font-semibold text-error">Blocked {{ LocalTime::format($c->blocked_at, 'M j, Y') }}</h2>
                <p class="text-admin-body text-ink">{{ $c->blocked_reason }}</p>
                <p class="text-label-s text-ink-secondary">They cannot book online or by phone.</p>
            </div>
            @can('customers.block')<x-filament::button color="gray" wire:click="unblock" wire:confirm="Unblock {{ $c->name }}? They can book again.">Unblock</x-filament::button>@endcan
        </section>
    @else
        @can('customers.block')
            <details class="drc-card px-5 py-4">
                <summary class="cursor-pointer text-admin-body font-medium text-ink">Block customer</summary>
                <form wire:submit="block" class="mt-3 flex flex-col gap-2">
                    <label for="block-reason" class="text-admin-body text-ink-secondary">Why? Staff see this when they try to book for them.</label>
                    <textarea id="block-reason" wire:model="blockReason" rows="2" maxlength="500" class="rounded-lg border border-border-strong bg-surface px-3 py-2 text-admin-body text-ink" @error('blockReason') aria-invalid="true" aria-describedby="block-reason-error" @enderror></textarea>
                    @error('blockReason')<p id="block-reason-error" class="text-admin-body text-error" role="alert">{{ $message }}</p>@enderror
                    <div><x-filament::button type="submit" color="danger">Block customer</x-filament::button></div>
                </form>
            </details>
        @endcan
    @endif

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="{{ $stat }} bg-brand-soft"><p class="text-h3 font-semibold text-gulf-deep">{{ $trips->count() }}</p><p class="text-label-s text-ink-secondary">Trips</p></div>
        <div class="{{ $stat }} bg-brand-soft"><p class="text-h3 font-semibold text-ink">{{ Money::format($this->paidCents()) }}</p><p class="text-label-s text-ink-secondary">Paid in total</p></div>
        <div @class([$stat, 'bg-success-bg' => $awaiting === 0, 'bg-error-bg' => $awaiting > 0])><p @class(['text-h3 font-semibold', 'text-success' => $awaiting === 0, 'text-error' => $awaiting > 0])>{{ Money::format($awaiting) }}</p><p class="text-label-s text-ink-secondary">Awaiting payment</p></div>
        <div @class([$stat, 'bg-success-bg' => $driver?->status === DriverStatus::Approved, 'bg-warning-bg' => $driver?->status !== DriverStatus::Approved])>
            <p @class(['text-h3 font-semibold', 'text-success' => $driver?->status === DriverStatus::Approved, 'text-warning' => $driver?->status !== DriverStatus::Approved])>{{ $driver?->status->label() ?? 'Not sent' }}</p><p class="text-label-s text-ink-secondary">License</p>
        </div>
    </div>

    <div class="grid grid-cols-[minmax(0,1fr)] items-start gap-5 xl:grid-cols-[minmax(0,1fr)_400px]">
        <section class="drc-card overflow-hidden" aria-labelledby="trips-h">
            <h2 id="trips-h" class="px-5 pb-2 pt-5 text-h4 font-semibold text-ink">Trips</h2>
            <ul>
                @forelse ($trips as $t)
                    @php($st = BookingStatus::for($t))
                    <li class="relative flex flex-wrap items-center gap-4 border-t border-border px-5 py-3 hover:bg-subtle/60">
                        <div class="w-40">
                            <a href="{{ ReservationWorkspace::getUrl(['number' => $t->number]) }}" class="text-admin-body font-medium text-ink after:absolute after:inset-0 focus-visible:outline-2 focus-visible:outline-gold">#{{ $t->number }}</a>
                            <p class="text-label-s text-ink-secondary">{{ LocalTime::format($t->pickup_at, 'M j') }} – {{ LocalTime::format($t->return_at, 'M j') }}</p>
                        </div>
                        <p class="min-w-0 flex-1 text-admin-body text-ink">{{ $t->vehicleClass->displayName() }}</p>
                        <x-status-badge :tone="$st->tone" :label="$st->label" />
                    </li>
                @empty
                    <li class="border-t border-border px-5 py-3 text-admin-body text-ink-secondary">No trips yet.</li>
                @endforelse
            </ul>
        </section>

        <section class="drc-card p-5 lg:p-6" aria-labelledby="id-h">
            <div class="mb-2 flex items-center justify-between gap-3">
                <h2 id="id-h" class="text-h4 font-semibold text-ink">ID details · {{ $revealed ? 'shown' : 'masked' }}</h2>
                @if ($driver && ! $revealed)
                    @can('drivers.view')<button type="button" wire:click="reveal" class="text-label-s font-medium text-gulf-deep hover:underline">Show (logged)</button>@endcan
                @endif
            </div>
            @if ($driver)
                <dl>
                    <div class="{{ $row }}"><dt class="text-ink-secondary">Date of birth</dt><dd>{{ $revealed ? $driver->dob : $driver->maskedDob() }}</dd></div>
                    <div class="{{ $row }}"><dt class="text-ink-secondary">License</dt><dd>{{ $revealed ? $driver->license_number : $driver->maskedLicense() }} · {{ $driver->license_state }}</dd></div>
                    <div class="{{ $row }}"><dt class="text-ink-secondary">Expires</dt><dd>{{ $driver->license_expires->format('M j, Y') }}</dd></div>
                    @if ($driver->address)<div class="{{ $row }}"><dt class="text-ink-secondary">Home address</dt><dd>{{ $driver->homeAddress() }}</dd></div>@endif
                    @if ($driver->policy_number)<div class="{{ $row }}"><dt class="text-ink-secondary">Insurance</dt><dd>{{ $revealed ? $driver->policy_number : $driver->maskedPolicy() }}{{ $driver->insurer ? ' · '.$driver->insurer : '' }}</dd></div>@endif
                </dl>
            @else
                <p class="text-admin-body text-ink-secondary">No license sent yet.</p>
            @endif
        </section>
    </div>
</x-filament-panels::page>
