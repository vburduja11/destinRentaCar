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
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                <p class="text-label-s text-ink-secondary">Charges up to the hold are captured from the deposit; the rest is released.</p>
                <x-filament::button size="xl" wire:click="addCharges" :disabled="$count === 0" icon="drc-arrow-right" icon-position="after">Add {{ $count }} {{ str('charge')->plural($count) }}</x-filament::button>
            </div>
        @endif
    </section>
</x-filament-panels::page>
