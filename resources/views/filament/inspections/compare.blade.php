{{-- Figma A07b iPad · Inspection — return compare (388:2937). --}}
@php
    use App\Domain\Inspections\InspectionChecklist;
    use App\Support\LocalTime;
    use App\Support\Money;
    $c = $this->comparison();
    $new = $c->newDamages->count();
    $added = $this->added();
    $priced = collect($c->charges)->filter->priced();
    $count = collect($selected)->intersect($priced->pluck('key'))->count();
    $tile = 'drc-card flex flex-col gap-1 p-4';
    $eyebrow = 'text-eyebrow font-semibold uppercase tracking-[0.12em] text-ink-secondary';
    $policy = app(\App\Domain\Settings\Policy::class);
@endphp
<x-filament-panels::page>
    @if ($new > 0)
        <div class="-mt-4 flex justify-end"><span class="flex items-center gap-1.5 rounded-full bg-error-bg px-3 py-1 text-label-s font-medium text-error"><x-filament::icon icon="drc-alert" class="size-4" />{{ $new }} new damage</span></div>
    @endif

    <div class="grid gap-4 md:grid-cols-3">
        <section class="{{ $tile }}" aria-label="Miles">
            <p class="{{ $eyebrow }}">Miles</p>
            <p class="text-h3 font-semibold tabular-nums text-ink">{{ number_format($c->pickup->odometer) }} → {{ number_format($c->return->odometer) }}</p>
            <p class="text-admin-body font-medium text-warning">{{ number_format($c->milesDriven) }} driven</p>
            <p class="flex flex-wrap items-center gap-2 text-caption text-ink-secondary">Allowed: {{ $c->milesAllowed !== null ? number_format($c->milesAllowed) : 'per policy' }} @unless ($policy->isApproved('trip.mileage_allowance_miles'))<x-policy-label variant="policy_pending" />@endunless</p>
        </section>
        <section class="{{ $tile }}" aria-label="Fuel">
            <p class="{{ $eyebrow }}">Fuel</p>
            @php
                $level = $c->return->fuel ?? \App\Domain\Inspections\Fuel::Empty;
                $deg = -90 + $level->value * 45;
            @endphp
            {{-- Fuel needle (D7 signature moment): swings from F to the level found, small overshoot. --}}
            <svg data-moment="fuel-needle" viewBox="0 0 120 70" class="h-[70px] w-[120px]" role="img" aria-label="Fuel gauge at {{ $level->label() }}">
                <path d="M14 62A46 46 0 0 1 106 62" fill="none" stroke="#DDE8E6" stroke-width="8" stroke-linecap="round"/>
                <path d="M14 62A46 46 0 0 1 27.5 29.5" fill="none" stroke="#D93A2B" stroke-width="8" stroke-linecap="round"/>
                <g font-family="Geist, sans-serif" font-size="9" font-weight="600" fill="#55666A" text-anchor="middle"><text x="8" y="68">E</text><text x="112" y="68">F</text><text x="60" y="10">1/2</text></g>
                <g class="drc-fuel-needle" style="--needle: {{ $deg }}deg"><path d="M60 62L58 26L60 22L62 26Z" fill="#0F1A1C"/></g>
                <circle cx="60" cy="62" r="5" fill="#0F1A1C"/>
            </svg>
            <p class="text-h3 font-semibold text-ink">{{ $c->pickup->fuel?->label() }} → {{ $c->return->fuel?->label() }}</p>
            <p @class(['text-admin-body font-medium', 'text-warning' => $c->fuelQuartersDown > 0, 'text-success' => $c->fuelQuartersDown === 0])>{{ $c->fuelQuartersDown > 0 ? \App\Domain\Inspections\Fuel::from(min(4, $c->fuelQuartersDown))->label().' tank down' : 'Same or more' }}</p>
            <p class="flex flex-wrap items-center gap-2 text-caption text-ink-secondary">Refuel charge per policy @unless ($policy->isApproved('money.refuel_charge_cents'))<x-policy-label variant="policy_pending" />@endunless</p>
        </section>
        <section class="{{ $tile }}" aria-label="Cleaning">
            <p class="{{ $eyebrow }}">Cleaning</p>
            <p class="text-h3 font-semibold text-ink">{{ InspectionChecklist::RATINGS[$c->pickup->cleanliness ?? 'good'] }} → {{ InspectionChecklist::RATINGS[$c->return->cleanliness ?? 'good'] }}</p>
            <p @class(['text-admin-body font-medium', 'text-warning' => $c->cleaningWorse, 'text-success' => ! $c->cleaningWorse])>{{ $c->cleaningWorse ? 'Needs cleaning' : 'Same as pickup' }}</p>
            <p class="flex flex-wrap items-center gap-2 text-caption text-ink-secondary">Cleaning fee per policy @unless ($policy->isApproved('money.cleaning_fee_cents'))<x-policy-label variant="needs_approval" />@endunless</p>
        </section>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ([['At pickup', $c->pickup, false], ['At return', $c->return, true]] as [$title, $insp, $highlight])
            <section class="drc-card flex flex-col gap-2 p-3" aria-label="{{ $title }}">
                <h2 class="text-label-m font-medium text-ink">{{ $title }} · {{ LocalTime::format($insp->completed_at, 'M j') }}</h2>
                @include('filament.inspections.diagram', ['vehicle' => $insp->vehicle, 'damages' => $insp->damages, 'small' => true, 'highlightNew' => $highlight])
            </section>
        @endforeach
    </div>

    <section class="drc-card flex flex-col gap-3 p-4" aria-labelledby="charges-title">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="charges-title" class="text-h4 font-semibold text-ink">{{ $added ? 'Charges added' : 'Add these charges to the return' }}</h2>
            @unless ($added)<p class="text-label-s text-ink-secondary">Staff can untick any line</p>@endunless
        </div>
        @if ($added)
            <ul class="flex flex-col">
                @foreach ($c->return->reservation->lines->where('inspection_id', $c->return->id) as $line)
                    <li class="flex justify-between gap-3 border-t border-border py-3 text-admin-body first:border-t-0"><span class="text-ink">{{ $line->label }}</span><span class="font-medium tabular-nums text-ink">{{ Money::format($line->amount_cents) }}</span></li>
                @endforeach
            </ul>
        @elseif ($c->charges === [])
            <p class="rounded-[14px] bg-success-bg px-4 py-3 text-admin-body text-success">Nothing to charge: same miles allowance, fuel, cleaning and no new damage.</p>
        @else
            <ul class="flex flex-col">
                @foreach ($c->charges as $line)
                    <li wire:key="charge-{{ $line->key }}" class="flex items-center gap-3 border-t border-border py-3 first:border-t-0">
                        <input type="checkbox" id="charge-{{ $line->key }}" value="{{ $line->key }}" wire:model.live="selected" @disabled(! $line->priced()) class="size-5 rounded border-border-strong text-ink accent-ink focus:ring-gold disabled:opacity-40">
                        <label for="charge-{{ $line->key }}" class="min-w-0 flex-1 text-admin-body text-ink">{{ $line->label }}
                            @if ($line->missing)<span class="block text-label-s text-ink-secondary">{{ $line->missing }}</span>@endif
                        </label>
                        <span class="font-medium tabular-nums text-ink">{{ $line->amountCents !== null ? Money::format($line->amountCents) : 'No price yet' }}</span>
                    </li>
                @endforeach
            </ul>
            @php($rc = app(\App\Domain\Inspections\ReturnCharges::class))
            @php($tax = $rc->taxOn(collect($c->charges)->filter(fn ($l) => $l->priced() && in_array($l->key, $selected, true))->map(fn ($l) => [$l->kind, (int) $l->amountCents])))
            @if ($tax > 0)
                <div class="flex justify-between gap-3 border-t border-border py-3 text-admin-body"><span class="text-ink-secondary">{{ $rc->taxLabel() }} on refuel, miles and cleaning</span><span class="font-medium tabular-nums text-ink">{{ Money::format($tax) }}</span></div>
            @endif
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                <p class="text-label-s text-ink-secondary">Charges up to the hold are captured from the deposit; the rest is released.</p>
                <x-filament::button size="xl" wire:click="addCharges" :disabled="$count === 0" icon="drc-arrow-right" icon-position="after">Add {{ $count }} {{ str('charge')->plural($count) }}</x-filament::button>
            </div>
        @endif
    </section>

    {{-- The deposit: settled here or by itself when rule 7's release time comes. --}}
    @php($deposit = $this->deposit())
    <section class="drc-card flex flex-wrap items-center gap-4 p-4" aria-labelledby="deposit-title">
        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-subtle text-ink"><x-filament::icon icon="drc-lock" class="size-5" /></span>
        <div class="min-w-0 flex-1">
            <h2 id="deposit-title" class="text-label-m font-medium text-ink">Deposit</h2>
            @if ($deposit === null)
                <p class="text-label-s text-ink-secondary">No deposit hold on this booking.</p>
            @elseif ($deposit->status === \App\Domain\Deposits\DepositStatus::Held)
                @php($owed = max(0, $c->return->reservation->balanceCents()))
                <p class="text-label-s text-ink-secondary">Hold {{ Money::format($deposit->amount_cents) }} on {{ ucfirst((string) $deposit->card_brand) }} •• {{ $deposit->card_last4 }}.
                    Settling keeps {{ Money::format(min($owed, $deposit->amount_cents)) }} and releases {{ Money::format($deposit->amount_cents - min($owed, $deposit->amount_cents)) }}{{ $owed > $deposit->amount_cents ? '; '.Money::format($owed - $deposit->amount_cents).' more goes on the saved card' : '' }}.
                    {{ $deposit->release_at ? 'Settles by itself '.LocalTime::format($deposit->release_at, 'M j, g:i A').'.' : '' }}</p>
            @else
                <p class="text-label-s text-ink-secondary">{{ $deposit->status->label() }} · kept {{ Money::format($deposit->kept_cents) }}, released {{ Money::format($deposit->amount_cents - $deposit->kept_cents) }}.</p>
            @endif
        </div>
        @if ($deposit?->status === \App\Domain\Deposits\DepositStatus::Held && auth()->user()?->can('deposits.settle'))
            <x-filament::button size="lg" color="gray" wire:click="settleDeposit" wire:confirm="Settle the deposit now?">Settle deposit now</x-filament::button>
        @elseif ($deposit)
            <x-status-badge :tone="$deposit->status->tone()" :label="$deposit->status->label()" />
        @endif
    </section>
</x-filament-panels::page>
