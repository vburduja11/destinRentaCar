{{-- Figma A01 "Dashboard" (378:1075). --}}
@php
    use App\Domain\Reservations\BookingStatus;
    use App\Filament\Pages\Calendar;
    use App\Filament\Pages\ReservationWorkspace;
    use App\Support\LocalTime;
    $board = $this->board();
    $next = $board->nextUp();
    $needs = $board->needs();
    $pickups = $board->pickups()->count();
    $returnsToday = collect($board->schedule())->whereIn('kind', ['return', 'collection'])->count();
    $needCount = array_sum($needs);
    $queues = [
        ['key' => 'licenses', 'label' => 'Licenses to review', 'icon' => 'drc-driver-approval', 'tone' => 'bg-warning-bg text-warning', 'url' => App\Filament\Pages\DriverApproval::getUrl()],
        ['key' => 'awaiting_payment', 'label' => 'Awaiting payment', 'icon' => 'drc-payments', 'tone' => 'bg-error-bg text-error', 'url' => App\Filament\Pages\Reservations::getUrl(['tab' => 'all', 'unpaid' => 1])],
        ['key' => 'change_requests', 'label' => 'Change requests', 'icon' => 'drc-calendar', 'tone' => 'bg-info-bg text-info', 'url' => App\Filament\Pages\Reservations::getUrl(['tab' => 'attention'])],
        ['key' => 'deposits_expiring', 'label' => 'Deposits expiring in 48 h', 'icon' => 'drc-lock', 'tone' => 'bg-warning-bg text-warning', 'url' => App\Filament\Pages\PaymentsDeposits::getUrl(['tab' => 'deposits'])],
        ['key' => 'failed_payments', 'label' => 'Failed payments', 'icon' => 'drc-alert', 'tone' => 'bg-error-bg text-error', 'url' => App\Filament\Pages\PaymentsDeposits::getUrl(['tab' => 'failed'])],
        ['key' => 'unsigned', 'label' => 'Unsigned agreements', 'icon' => 'drc-agreements', 'tone' => 'bg-info-bg text-info', 'url' => App\Filament\Pages\Agreements::getUrl()],
        ['key' => 'overdue', 'label' => 'Overdue returns', 'icon' => 'drc-clock', 'tone' => 'bg-subtle text-ink-secondary', 'url' => App\Filament\Pages\Reservations::getUrl(['tab' => 'returns'])],
        ['key' => 'inspections', 'label' => 'Inspections to finish', 'icon' => 'drc-inspections', 'tone' => 'bg-info-bg text-info', 'url' => App\Filament\Pages\InspectionsList::getUrl()],
    ];
    $kinds = ['pickup' => ['Pickup', 'brand'], 'delivery' => ['Delivery', 'info'], 'return' => ['Return', 'accent'], 'collection' => ['Collection', 'neutral']];
    $placeName = fn ($r, $kind) => in_array($kind, ['delivery', 'collection'], true) ? 'Custom location'
        : (($kind === 'pickup' ? $r->pickupLocation : $r->returnLocation)?->type?->value === 'office' ? 'Our office' : (($kind === 'pickup' ? $r->pickupLocation : $r->returnLocation)?->siteTitle() ?? ''));
@endphp
<x-filament-panels::page>
    <div class="-mt-4 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[32px] font-semibold leading-10 tracking-[-0.02em] text-ink">{{ $this->greeting() }}</h1>
            <p class="text-h5 text-ink-secondary">{{ $this->dateLine() }}</p>
        </div>
    </div>

    @if ($next)
        @php($c = BookingStatus::checks($next))
        <section class="rounded-[28px] bg-ink p-6 text-white lg:p-8" aria-labelledby="next-up">
            <p class="flex items-center gap-2 text-eyebrow font-semibold uppercase tracking-[0.14em] text-gulf"><x-filament::icon icon="drc-clock" class="size-4" />
                Next up · pickup at {{ LocalTime::format($next->pickup_at, 'g:i A') }}{{ $next->pickup_at->isFuture() ? ' · in '.now()->diffForHumans($next->pickup_at, ['syntax' => Carbon\CarbonInterface::DIFF_ABSOLUTE, 'short' => false, 'parts' => 1]) : '' }}</p>
            <div class="mt-4 flex flex-wrap items-center gap-5">
                <span class="flex size-14 items-center justify-center rounded-full bg-gulf text-ink" aria-hidden="true"><x-filament::icon icon="drc-customers" class="size-6" /></span>
                <div class="min-w-0 flex-1">
                    <h2 id="next-up" class="text-h3 font-semibold">{{ $next->customer?->name }}</h2>
                    <p class="text-h5 text-white/80">{{ $next->vehicle?->label() ?? $next->vehicleClass->displayName() }} · {{ $next->pickup_address ? 'Delivery' : 'At our office' }} · #{{ $next->number }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <span @class(['rounded-full px-3 py-1 text-label-s font-medium', 'bg-success-bg text-success' => $c['paid'], 'bg-error-bg text-error' => ! $c['paid']])>{{ $c['paid'] ? '✓ Paid in full' : 'Awaiting payment' }}</span>
                        <span @class(['rounded-full px-3 py-1 text-label-s font-medium', 'bg-success-bg text-success' => $c['license'] === 'ok', 'bg-warning-bg text-warning' => $c['license'] !== 'ok'])>{{ $c['license'] === 'ok' ? '✓ License OK' : ($c['license'] === 'review' ? 'License to review' : 'No license yet') }}</span>
                        <span @class(['rounded-full px-3 py-1 text-label-s font-medium', 'bg-success-bg text-success' => $c['signed'], 'bg-warning-bg text-warning' => ! $c['signed']])>{{ $c['signed'] ? '✓ Signed' : 'Not signed yet' }}</span>
                    </div>
                </div>
                <div class="flex flex-col items-center gap-3">
                    @if ($c['paid'])
                        <button type="button" wire:click="startPickup({{ $next->id }})" class="inline-flex h-14 items-center gap-2 rounded-full bg-gulf px-7 text-label-l font-semibold text-ink hover:brightness-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold">Start pickup <x-filament::icon icon="drc-arrow-right-ink" class="size-5" /></button>
                    @else
                        <a href="{{ ReservationWorkspace::getUrl(['number' => $next->number, 'pay' => 1]) }}" class="inline-flex h-14 items-center gap-2 rounded-full bg-gulf px-7 text-label-l font-semibold text-ink">Take payment <x-filament::icon icon="drc-arrow-right-ink" class="size-5" /></a>
                    @endif
                    <a href="{{ ReservationWorkspace::getUrl(['number' => $next->number]) }}" class="text-label-l font-semibold text-white hover:underline">Open booking</a>
                </div>
            </div>
        </section>
    @endif

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <a href="{{ App\Filament\Pages\Counter::getUrl() }}" class="flex flex-col gap-1 rounded-[24px] bg-brand-soft px-5 py-5 hover:brightness-[0.98]"><span class="text-[40px] font-semibold leading-none text-gulf-deep"><span class="drc-count" style="--to: {{ (int) ($pickups) }}" aria-hidden="true"></span><span class="sr-only">{{ $pickups }}</span></span><span class="text-admin-body text-ink-secondary">Pickups today</span></a>
        <a href="{{ App\Filament\Pages\Counter::getUrl(['tab' => 'returns']) }}" class="flex flex-col gap-1 rounded-[24px] bg-info-bg px-5 py-5 hover:brightness-[0.98]"><span class="text-[40px] font-semibold leading-none text-info"><span class="drc-count" style="--to: {{ (int) ($returnsToday) }}" aria-hidden="true"></span><span class="sr-only">{{ $returnsToday }}</span></span><span class="text-admin-body text-ink-secondary">Returns today</span></a>
        <a href="{{ App\Filament\Pages\Reservations::getUrl(['tab' => 'out']) }}" class="flex flex-col gap-1 rounded-[24px] bg-subtle px-5 py-5 hover:brightness-[0.98]"><span class="text-[40px] font-semibold leading-none text-ink"><span class="drc-count" style="--to: {{ (int) ($board->outNow()) }}" aria-hidden="true"></span><span class="sr-only">{{ $board->outNow() }}</span></span><span class="text-admin-body text-ink-secondary">Out now</span></a>
        <a href="{{ App\Filament\Pages\Reservations::getUrl(['tab' => 'attention']) }}" class="flex flex-col gap-1 rounded-[24px] bg-warning-bg px-5 py-5 hover:brightness-[0.98]"><span class="text-[40px] font-semibold leading-none text-warning"><span class="drc-count" style="--to: {{ (int) ($needCount) }}" aria-hidden="true"></span><span class="sr-only">{{ $needCount }}</span></span><span class="text-admin-body text-ink-secondary">Needs you</span></a>
    </div>

    @if ($board->dayDone())
        {{-- Day done (D7 signature moment): a Gulf wave washes across and reveals the message. --}}
        <section data-moment="day-done" class="relative flex items-center gap-3 overflow-hidden rounded-[24px] bg-success-bg px-5 py-4" role="status">
            <span class="drc-day-wave pointer-events-none absolute inset-y-0 -left-1/2 w-1/2 bg-gradient-to-r from-transparent via-gulf/40 to-transparent" aria-hidden="true"></span>
            <span class="drc-day-text flex items-center gap-3"><x-filament::icon icon="drc-check" class="size-6 text-success" /><span class="text-h4 font-semibold text-success">All returns checked in</span><span class="text-admin-body text-ink-secondary">Nothing left due back today.</span></span>
        </section>
    @endif

    <div class="grid grid-cols-[minmax(0,1fr)] items-start gap-5 xl:grid-cols-[minmax(0,1fr)_520px]">
        <section class="drc-card overflow-hidden" aria-labelledby="sched">
            <div class="flex items-center justify-between px-6 pb-3 pt-6">
                <h2 id="sched" class="text-h4 font-semibold text-ink">Today's schedule</h2>
                <a href="{{ Calendar::getUrl() }}" class="text-label-m font-medium text-gulf-deep hover:underline">See calendar</a>
            </div>
            <ul>
                @forelse ($board->schedule() as $item)
                    @php($r = $item['reservation'])
                    <li class="border-t border-border">
                        <a href="{{ ReservationWorkspace::getUrl(['number' => $r->number]) }}" class="flex items-center gap-4 px-6 py-4 hover:bg-subtle/60 focus-visible:outline-2 focus-visible:outline-gold">
                            <span class="w-20 shrink-0 text-admin-body font-medium tabular-nums text-ink">{{ LocalTime::format($item['at'], 'g:i A') }}</span>
                            <x-status-badge :tone="$kinds[$item['kind']][1]" :label="$kinds[$item['kind']][0]" class="w-28" />
                            <span class="min-w-0 flex-1"><span class="block text-admin-body text-ink">{{ $r->customer?->name }}</span>
                                <span class="block truncate text-label-s text-ink-secondary">{{ $r->vehicleClass->displayName() }} · {{ $placeName($r, $item['kind']) }}</span></span>
                            <x-filament::icon icon="drc-chevron-right" class="size-5 text-ink-secondary" />
                        </a>
                    </li>
                @empty
                    <li class="border-t border-border px-6 py-6 text-admin-body text-ink-secondary">Nothing scheduled today.</li>
                @endforelse
            </ul>
        </section>

        <section class="drc-card overflow-hidden" aria-labelledby="needs">
            <div class="flex items-center justify-between px-6 pb-3 pt-6">
                <h2 id="needs" class="text-h4 font-semibold text-ink">Needs you</h2>
                <x-status-badge :tone="$needCount > 0 ? 'warning' : 'success'" :label="$needCount.' '.str('item')->plural($needCount)" />
            </div>
            <ul>
                @foreach ($queues as $q)
                    <li class="border-t border-border">
                        <a href="{{ $q['url'] }}" class="flex items-center gap-4 px-6 py-3.5 hover:bg-subtle/60 focus-visible:outline-2 focus-visible:outline-gold">
                            <span class="flex size-9 items-center justify-center rounded-xl {{ $q['tone'] }}"><x-filament::icon :icon="$q['icon']" class="size-5" /></span>
                            <span class="flex-1 text-admin-body text-ink">{{ $q['label'] }}</span>
                            <span @class(['text-h5 font-semibold tabular-nums', 'text-ink' => $needs[$q['key']] > 0, 'text-ink-muted' => $needs[$q['key']] === 0])>{{ $needs[$q['key']] }}</span>
                            <x-filament::icon icon="drc-chevron-right" class="size-5 text-ink-secondary" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</x-filament-panels::page>
