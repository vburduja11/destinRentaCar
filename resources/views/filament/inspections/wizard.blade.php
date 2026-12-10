{{-- Figma A07 iPad · Inspection (388:2714). One job per screen; each step saves. --}}
@php
    use App\Domain\Inspections\InspectionChecklist;
    use App\Support\Money;
    $inspection = $this->inspection();
    $isReturn = $this->isReturn();
    $field = 'h-12 rounded-[14px] border-[1.5px] border-border-strong bg-surface px-4 text-admin-body text-ink focus:border-ink focus:outline-none';
    $choice = 'flex items-center justify-center rounded-[14px] border-[1.5px] px-4 text-label-m font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold';
    $on = 'border-gulf-deep bg-brand-soft text-ink';
    $off = 'border-border-strong bg-surface text-ink-secondary hover:bg-subtle';
    $err = fn ($key) => $errors->has($key) ? '<p class="text-label-s font-medium text-error" role="alert">'.e($errors->first($key)).'</p>' : '';
@endphp
<x-filament-panels::page>
    <div class="-mt-4 flex justify-end"><p class="text-caption font-medium text-success">{{ $this->savedLine() }}</p></div>

    <nav aria-label="Inspection steps">
        <ol class="grid grid-cols-5 gap-2.5">
            @foreach (InspectionChecklist::STEPS as $n => $name)
                @php $state = $this->statusOf($n); @endphp
                <li>
                    <button type="button" wire:click="goTo({{ $n }})" @disabled($state === 'later') @if ($state === 'current') aria-current="step" @endif
                        @class(['flex h-12 w-full items-center justify-center gap-2 rounded-full border text-label-m font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold',
                            'border-transparent bg-brand-soft text-gulf-deep' => $state === 'current',
                            'border-border bg-surface text-ink hover:bg-subtle' => $state === 'done',
                            'border-border bg-surface text-ink-secondary' => $state === 'later'])>
                        @if ($state === 'done')
                            <span class="flex size-6 items-center justify-center rounded-full bg-success-bg text-success"><x-filament::icon icon="drc-check" class="size-3.5" /></span>
                        @else
                            <span @class(['flex size-6 items-center justify-center rounded-full text-caption', 'bg-ink text-white' => $state === 'current', 'bg-subtle' => $state === 'later'])>{{ $n }}</span>
                        @endif
                        <span class="max-md:sr-only">{{ $name }}</span>
                    </button>
                </li>
            @endforeach
        </ol>
    </nav>

    <div wire:key="step-{{ $step }}" class="drc-step-in">
    @switch($step)
        @case(1)
            <section class="drc-card flex flex-col gap-6 p-6" aria-labelledby="s1">
                <h2 id="s1" class="text-h4 font-semibold text-ink">Car &amp; miles</h2>
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-2 text-label-m font-medium text-ink">Car</legend>
                    <div class="flex flex-wrap gap-2.5">
                        @forelse ($this->cars() as $car)
                            <button type="button" wire:click="$set('vehicleId', {{ $car->id }})" aria-pressed="{{ $vehicleId === $car->id ? 'true' : 'false' }}" @disabled($isReturn && $vehicleId !== $car->id)
                                class="{{ $choice }} h-14 min-w-36 flex-col !items-start {{ $vehicleId === $car->id ? $on : $off }} disabled:opacity-50">
                                <span class="text-ink">{{ $car->vehicleClass->name }}@if ($car->vehicle_class_id !== $inspection->reservation->vehicle_class_id) <span class="text-caption font-medium text-gulf-deep">· similar, price as booked</span>@endif</span>
                                <span class="text-caption text-ink-secondary">{{ $car->plateLine() }}{{ $car->odometer ? ' · '.number_format($car->odometer).' mi' : '' }}</span>
                            </button>
                        @empty
                            <div class="flex flex-col gap-1 text-admin-body text-ink-secondary">
                                <p class="font-medium text-ink">No {{ $inspection->reservation->vehicleClass->name }} is ready yet, and no similar one is free.</p>
                                @foreach ($this->carsCleaning() as $dirty)
                                    <p class="flex flex-wrap items-center gap-3">{{ $dirty->plateLine() }} is being cleaned.
                                        <x-filament::button size="sm" icon="heroicon-o-check-circle" wire:click="markReady({{ $dirty->id }})" wire:loading.attr="disabled">Mark ready</x-filament::button></p>
                                @endforeach
                                @foreach ($this->carsOut() as $out)
                                    <p>{{ $out->vehicle->plateLine() }} is still out on <a href="{{ \App\Filament\Pages\ReservationWorkspace::getUrl(['number' => $out->number]) }}" class="font-semibold text-gulf-deep hover:underline">#{{ $out->number }}</a>, due back {{ \App\Support\LocalTime::format($out->return_at, 'M j, g:i A') }}{{ $out->return_at->isPast() ? ' (late)' : '' }}.</p>
                                @endforeach
                                <p>Check it in when it is back, or mark a car Ready in Fleet.</p>
                            </div>
                        @endforelse
                    </div>
                    {!! $err('vehicleId') !!}
                </fieldset>
                <div class="grid gap-6 md:grid-cols-2">
                    <label class="flex flex-col gap-2">
                        <span class="text-label-m font-medium text-ink">Miles on the dashboard</span>
                        <input type="text" inputmode="numeric" wire:model="odometer" autocomplete="off" class="{{ $field }} h-14 text-h4 tabular-nums" placeholder="12,480">
                        {!! $err('odometer') !!}
                    </label>
                    <div class="flex flex-col gap-2">
                        <span class="text-label-m font-medium text-ink" id="fuel-label">Fuel</span>
                        <div class="grid grid-cols-5 gap-2" role="group" aria-labelledby="fuel-label">
                            @foreach (['E', '1/4', '1/2', '3/4', 'F'] as $level)
                                <button type="button" wire:click="$set('fuel', '{{ $level }}')" aria-pressed="{{ $fuel === $level ? 'true' : 'false' }}" class="{{ $choice }} h-14 {{ $fuel === $level ? $on : $off }}">{{ $level }}</button>
                            @endforeach
                        </div>
                        {!! $err('fuel') !!}
                    </div>
                </div>
                <div class="flex flex-col gap-2">
                    <span class="text-label-m font-medium text-ink">Dashboard photo</span>
                    @php $dash = $inspection->photos->firstWhere('kind', 'dashboard'); @endphp
                    <div class="flex flex-wrap items-center gap-4">
                        @if ($dashboardPhoto?->isPreviewable())
                            <img src="{{ $dashboardPhoto->temporaryUrl() }}" alt="New dashboard photo" class="h-24 w-36 rounded-xl object-cover">
                        @elseif ($dash)
                            <img src="{{ $dash->url() }}" alt="Dashboard photo" class="h-24 w-36 rounded-xl object-cover" referrerpolicy="no-referrer">
                        @endif
                        <label class="{{ $choice }} h-12 cursor-pointer gap-2 {{ $off }} focus-within:outline-2 focus-within:outline-gold">
                            <x-filament::icon icon="heroicon-o-camera" class="size-4" />{{ $dash || $dashboardPhoto ? 'Retake photo' : 'Take photo' }}
                            <input type="file" accept="image/*" capture="environment" wire:model="dashboardPhoto" class="sr-only">
                        </label>
                        <span wire:loading wire:target="dashboardPhoto" class="text-label-s text-ink-secondary">Uploading…</span>
                    </div>
                    <p class="text-caption text-ink-secondary">Proof of the miles and fuel. Stored as WebP; the original is not kept.</p>
                    {!! $err('dashboardPhoto') !!}
                </div>
                <div class="flex justify-end"><x-filament::button size="xl" wire:click="saveCarAndMiles" icon="drc-arrow-right" icon-position="after">Next</x-filament::button></div>
            </section>
            @break

        @case(2)
            <section class="drc-card flex flex-col gap-6 p-6" aria-labelledby="s2" x-data="{ wrong: @js($somethingWrong) }">
                <h2 id="s2" class="text-h4 font-semibold text-ink">Is everything working?</h2>
                <div class="grid gap-3 md:grid-cols-2">
                    <button type="button" wire:click="allGood" class="{{ $choice }} h-20 gap-2 text-h4 {{ $on }}"><x-filament::icon icon="drc-check" class="size-5" />Yes, all good</button>
                    <button type="button" x-on:click="wrong = true" class="{{ $choice }} h-20 text-h4" :class="wrong ? '{{ $on }}' : '{{ $off }}'">Something is wrong</button>
                </div>
                <div x-show="wrong" x-cloak class="flex flex-col gap-4">
                    <p class="text-label-m text-ink-secondary">Tap only what needs fixing. Everything else stays OK.</p>
                    <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach (InspectionChecklist::checks() as $key => $label)
                            @php $issue = ($checks[$key] ?? 'ok') === 'issue'; @endphp
                            <button type="button" wire:click="$set('checks.{{ $key }}', '{{ $issue ? 'ok' : 'issue' }}')" aria-pressed="{{ $issue ? 'true' : 'false' }}"
                                class="{{ $choice }} h-14 !justify-start gap-2 text-left {{ $issue ? 'border-error bg-error-bg text-ink' : $off }}">
                                <x-filament::icon :icon="$issue ? 'drc-alert' : 'drc-check'" @class(['size-4 shrink-0', 'text-error' => $issue, 'text-success' => ! $issue]) />{{ $label }}
                            </button>
                        @endforeach
                    </div>
                    <label class="flex flex-col gap-2"><span class="text-label-m font-medium text-ink">What is wrong?</span>
                        <input type="text" wire:model="checkNote" maxlength="500" class="{{ $field }}" placeholder="For example: front brakes squeak"></label>
                    <div class="flex justify-end"><x-filament::button size="xl" wire:click="saveQuickCheck" icon="drc-arrow-right" icon-position="after">Next</x-filament::button></div>
                </div>
            </section>
            @break

        @case(3)
            @php $damages = $inspection->damages; @endphp
            <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_380px]"
                x-data="{ pending: null,
                    mark(side, e) {
                        let x = 50, y = 50;
                        if (e) { const r = e.currentTarget.getBoundingClientRect(); x = Math.round((e.clientX - r.left) / r.width * 1000) / 10; y = Math.round((e.clientY - r.top) / r.height * 1000) / 10; }
                        this.pending = { side, x, y };
                        $wire.set('damageSide', side, false); $wire.set('damageX', x, false); $wire.set('damageY', y, false);
                        this.$nextTick(() => this.$refs.kind?.focus());
                    } }"
                x-on:damage-added.window="pending = null">
                <section class="drc-card flex flex-col gap-5 p-4" aria-labelledby="s3">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="s3" class="text-h4 font-semibold text-ink">{{ $isReturn ? 'Tap any side with new damage' : 'Tap any side where you see damage' }}</h2>
                        <span class="flex items-center gap-1.5 rounded-full bg-subtle px-3 py-1 text-caption font-medium text-ink-secondary"><x-filament::icon icon="drc-car" class="size-3.5" />{{ InspectionChecklist::DIAGRAMS[InspectionChecklist::diagramFor($inspection->vehicle?->body_type)] }} diagram · {{ $inspection->reservation->vehicleClass->displayName() }}</span>
                    </div>
                    @include('filament.inspections.diagram', ['vehicle' => $inspection->vehicle, 'damages' => $damages, 'tappable' => true, 'highlightNew' => $isReturn])
                    {!! $err('damageSide') !!}{!! $err('damageX') !!}

                    <div x-show="pending" x-cloak class="flex flex-col gap-4 rounded-[14px] bg-subtle p-4" role="group" aria-label="New damage">
                        <p class="text-label-m font-medium text-ink">New damage on the <span x-text="pending ? { left: 'left side', right: 'right side', front: 'front', rear: 'rear' }[pending.side] : ''"></span></p>
                        <div class="flex flex-wrap gap-2" role="group" aria-label="Kind of damage">
                            @foreach (InspectionChecklist::DAMAGE_KINDS as $key => $label)
                                <button type="button" @if ($loop->first) x-ref="kind" @endif wire:click="$set('damageKind', '{{ $key }}')" aria-pressed="{{ $damageKind === $key ? 'true' : 'false' }}" class="{{ $choice }} h-11 {{ $damageKind === $key ? $on : $off }}">{{ $label }}</button>
                            @endforeach
                        </div>
                        {!! $err('damageKind') !!}
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="flex flex-col gap-1.5"><span class="text-label-s font-medium text-ink">Where exactly</span><input type="text" wire:model="damagePart" maxlength="80" class="{{ $field }}" placeholder="Left rear bumper"></label>
                            @if ($isReturn)
                                <label class="flex flex-col gap-1.5"><span class="text-label-s font-medium text-ink">Repair cost (optional)</span><input type="text" inputmode="decimal" wire:model="damageCost" class="{{ $field }}" placeholder="$0.00"></label>
                            @else
                                <label class="flex flex-col gap-1.5"><span class="text-label-s font-medium text-ink">Note (optional)</span><input type="text" wire:model="damageNote" maxlength="500" class="{{ $field }}"></label>
                            @endif
                        </div>
                        {!! $err('damageCost') !!}
                        <div class="flex flex-wrap items-center gap-3">
                            <label class="{{ $choice }} h-11 cursor-pointer gap-2 {{ $off }} focus-within:outline-2 focus-within:outline-gold">
                                <x-filament::icon icon="heroicon-o-camera" class="size-4" />{{ $damagePhoto ? 'Photo added' : 'Add photo' }}
                                <input type="file" accept="image/*" capture="environment" wire:model="damagePhoto" class="sr-only">
                            </label>
                            <span wire:loading wire:target="damagePhoto" class="text-label-s text-ink-secondary">Uploading…</span>
                            <span class="flex-1"></span>
                            <x-filament::button color="gray" x-on:click="pending = null">Cancel</x-filament::button>
                            <x-filament::button wire:click="addDamage" wire:loading.attr="disabled" wire:target="addDamage,damagePhoto">Mark damage</x-filament::button>
                        </div>
                        {!! $err('damagePhoto') !!}
                    </div>
                </section>

                <section class="drc-card flex flex-col gap-3 p-4" aria-labelledby="marked">
                    <h2 id="marked" class="text-h4 font-semibold text-ink">Marked damage</h2>
                    @forelse ($damages as $d)
                        <div wire:key="damage-{{ $d->id }}" class="flex items-center gap-3 rounded-[14px] bg-subtle px-3 py-3">
                            <span @class(['flex size-8 shrink-0 items-center justify-center rounded-full text-label-m font-semibold text-white', 'bg-error' => $isReturn && $d->isNew(), 'bg-ink' => ! ($isReturn && $d->isNew())])>{{ $d->number }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="text-admin-body text-ink">{{ $d->label() }}</p>
                                <p class="text-caption text-ink-secondary">{{ $d->isNew() ? '' : 'At pickup · ' }}{{ $d->photos->count() }} {{ str('photo')->plural($d->photos->count()) }}{{ $d->cost_cents ? ' · '.Money::format($d->cost_cents) : '' }}</p>
                            </div>
                            @if ($d->isNew())
                                <button type="button" wire:click="removeDamage({{ $d->id }})" wire:confirm="Remove damage #{{ $d->number }}?" class="rounded-md text-label-s font-medium text-error hover:underline" aria-label="Remove damage {{ $d->number }}">Remove</button>
                            @endif
                        </div>
                    @empty
                        <p class="rounded-[14px] bg-subtle px-4 py-6 text-center text-admin-body text-ink-secondary">No damage marked.</p>
                    @endforelse
                    <x-filament::button size="xl" wire:click="saveDamage" icon="drc-arrow-right" icon-position="after" class="mt-2 w-full">{{ $damages->contains(fn ($d) => $d->isNew()) ? 'Next' : 'No '.($isReturn ? 'new ' : '').'damage · Next' }}</x-filament::button>
                </section>
            </div>
            @break

        @case(4)
            <section class="drc-card flex flex-col gap-4 p-6" aria-labelledby="s4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="s4" class="text-h4 font-semibold text-ink">Condition</h2>
                    <p class="text-label-s text-ink-secondary">Everything is Good unless you change it. A cost only on Fair or Poor.</p>
                </div>
                @foreach (array_merge(InspectionChecklist::areas(), ['_clean' => 'Cleanliness inside']) as $key => $label)
                    @php $rating = $key === '_clean' ? $cleanliness : ($areas[$key]['rating'] ?? 'good'); $model = $key === '_clean' ? 'cleanliness' : "areas.{$key}.rating"; @endphp
                    <div wire:key="area-{{ $key }}" class="grid items-center gap-3 border-border py-2 md:grid-cols-[minmax(0,1fr)_auto_200px] [&:not(:last-child)]:border-b">
                        <span class="text-admin-body font-medium text-ink" id="area-{{ $key }}">{{ $label }}</span>
                        <div class="grid grid-cols-3 gap-1.5" role="group" aria-labelledby="area-{{ $key }}">
                            @foreach (InspectionChecklist::RATINGS as $value => $name)
                                <button type="button" wire:click="$set('{{ $model }}', '{{ $value }}')" aria-pressed="{{ $rating === $value ? 'true' : 'false' }}"
                                    class="{{ $choice }} h-11 w-20 {{ $rating === $value ? ($value === 'good' ? $on : ($value === 'fair' ? 'border-warning bg-warning-bg text-ink' : 'border-error bg-error-bg text-ink')) : $off }}">{{ $name }}</button>
                            @endforeach
                        </div>
                        @if ($key !== '_clean' && $rating !== 'good')
                            <input type="text" inputmode="decimal" wire:model="areas.{{ $key }}.cost" aria-label="Cost to fix: {{ $label }}" class="{{ $field }} h-11" placeholder="Cost $0.00">
                        @else
                            <span></span>
                        @endif
                        @if ($key !== '_clean'){!! $err("areas.{$key}.cost") !!}@endif
                    </div>
                @endforeach
                <div class="flex justify-end"><x-filament::button size="xl" wire:click="saveCondition" icon="drc-arrow-right" icon-position="after">Next</x-filament::button></div>
            </section>
            @break

        @case(5)
            @php $issues = collect($inspection->checks ?? [])->filter(fn ($v) => $v === 'issue')->count(); @endphp
            <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_420px]">
                <section class="drc-card flex flex-col gap-4 p-6" aria-labelledby="s5">
                    <h2 id="s5" class="text-h4 font-semibold text-ink">Check with the renter</h2>
                    <dl class="grid gap-x-6 sm:grid-cols-2">
                        @foreach ([
                            'Car' => $inspection->vehicle?->label(),
                            'Miles' => $inspection->odometer !== null ? number_format($inspection->odometer) : '—',
                            'Fuel' => $inspection->fuel?->label() ?? '—',
                            'Quick check' => $issues === 0 ? 'All 15 OK' : $issues.' to fix',
                            'Damage' => $inspection->damages->count() === 0 ? 'None marked' : $inspection->damages->count().' marked'.($isReturn ? ' · '.$inspection->damages->filter->isNew()->count().' new' : ''),
                            'Condition' => collect($inspection->conditions ?? [])->filter(fn ($a) => ($a['rating'] ?? 'good') !== 'good')->count() === 0 ? 'All Good' : collect($inspection->conditions)->filter(fn ($a) => ($a['rating'] ?? 'good') !== 'good')->count().' Fair or Poor',
                        ] as $label => $value)
                            <div class="flex justify-between gap-3 border-b border-border py-3"><dt class="text-ink-secondary">{{ $label }}</dt><dd class="font-medium text-ink">{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                    @include('filament.inspections.diagram', ['vehicle' => $inspection->vehicle, 'damages' => $inspection->damages, 'small' => true, 'highlightNew' => $isReturn])
                </section>
                @php
                    $onlineSig = app(\App\Domain\Inspections\Inspections::class)->onlineAgreementSignature($inspection);
                    $signedAt = $onlineSig ? (new \App\Domain\Documents\DocumentFacts($inspection->reservation))->agreement()?->renter_signed_at : null;
                @endphp
                @if ($onlineSig)
                    <section class="drc-card flex flex-col gap-3 p-4" aria-labelledby="sig">
                        <h2 id="sig" class="text-label-m font-medium text-ink">Renter · {{ $inspection->reservation->customer?->name }}</h2>
                        <p class="text-label-s text-ink-secondary">“We hereby acknowledge the vehicle condition as outlined on this form.” Staff: {{ auth()->user()?->name }}</p>
                        <div class="flex items-start gap-3 rounded-[14px] bg-success-bg px-3.5 py-3 text-label-s text-ink">
                            <x-filament::icon icon="heroicon-o-check-badge" class="mt-0.5 size-5 shrink-0 text-success" />
                            <span>Signed online with the rental agreement{{ $signedAt ? ' · '.\App\Support\LocalTime::format($signedAt, 'M j, g:i A') : '' }}<span class="block text-ink-secondary">The renter’s signature is added to this report automatically. No need to sign again.</span></span>
                        </div>
                        {!! $err('signature') !!}
                        <x-filament::button size="xl" wire:click="finish" icon="drc-arrow-right" icon-position="after" class="w-full">Finish inspection</x-filament::button>
                    </section>
                @else
                    <section class="drc-card flex flex-col gap-3 p-4" x-data="signaturePad('signature')" aria-labelledby="sig">
                        <h2 id="sig" class="text-label-m font-medium text-ink">Renter · {{ $inspection->reservation->customer?->name }}</h2>
                        <p class="text-label-s text-ink-secondary">“We hereby acknowledge the vehicle condition as outlined on this form.” Staff: {{ auth()->user()?->name }}</p>
                        <div class="relative rounded-[14px] border-[1.5px] border-dashed {{ $errors->has('signature') ? 'border-error' : 'border-border-strong' }} bg-subtle">
                            <canvas x-ref="canvas" wire:ignore width="600" height="200" class="block h-auto w-full touch-none text-ink" role="img" aria-label="Signature pad for the renter"></canvas>
                            <p x-show="empty" class="pointer-events-none absolute inset-0 flex items-center justify-center text-admin-body text-ink-secondary">Sign here with a finger</p>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-caption" :class="empty ? 'text-ink-secondary' : 'text-success'" x-text="empty ? 'Waiting' : 'Signed'"></span>
                            <button type="button" x-on:click="clear()" class="text-label-s font-medium text-gulf-deep hover:underline">Clear</button>
                        </div>
                        {!! $err('signature') !!}
                        @if ($isReturn)
                            <label class="flex items-start gap-3 rounded-[14px] bg-subtle px-3 py-2.5 text-label-s text-ink">
                                <input type="checkbox" wire:model.live="renterAbsent" class="mt-0.5 size-5 rounded border-border-strong text-ink accent-ink focus:ring-gold">
                                <span>Renter not present (self-service drop-off)<span class="block text-ink-secondary">The return is recorded without a signature.</span></span>
                            </label>
                        @endif
                        <x-filament::button size="xl" wire:click="finish" icon="drc-arrow-right" icon-position="after" class="w-full">Finish inspection</x-filament::button>
                    </section>
                @endif
            </div>
            @break
    @endswitch
    </div>
</x-filament-panels::page>
