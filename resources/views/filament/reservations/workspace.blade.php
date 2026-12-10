{{-- Figma A05 "Booking workspace (scrolls)" (386:2174), iPad 386:2569. --}}
@php
    use App\Domain\Reservations\ReservationStatus;
    use App\Filament\Pages\Reservations;
    use App\Filament\Pages\ReservationWorkspace;
    use App\Support\LocalTime;
    use App\Support\Money;
    $r = $this->booking();
    $status = $this->status();
    $owed = $this->owed();
    $canEdit = auth()->user()?->can('reservations.edit');
    $change = $this->requestedChange();
    $card = 'drc-card p-5 lg:p-6';
    $row = 'grid grid-cols-[120px_minmax(0,1fr)] gap-3 border-b border-border py-3 last:border-0 text-admin-body';
    $act = 'inline-flex h-11 items-center gap-2 rounded-full border-[1.5px] border-border-strong bg-surface px-4 text-label-m font-medium text-ink hover:bg-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold disabled:cursor-not-allowed disabled:opacity-50';
    $place = fn (?object $loc, ?string $address) => $address !== null ? 'Custom location · '.$address : ($loc?->type?->value === 'office' ? 'Our office' : ($loc?->siteTitle() ?? '—'));
@endphp
<x-filament-panels::page>
    {{-- Header --}}
    <div class="-mt-4 flex flex-wrap items-start justify-between gap-4">
        <div class="flex min-w-0 flex-col gap-1.5">
            <a href="{{ Reservations::getUrl() }}" class="inline-flex w-fit items-center gap-1 text-label-m font-medium text-gulf-deep hover:underline"><x-filament::icon icon="drc-chevron-left" class="size-4" />Reservations</a>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-[32px] font-semibold leading-10 tracking-[-0.02em] text-ink">#{{ $r->number }}</h1>
                <x-status-badge :tone="$status->tone" :label="$status->label" />
                <x-status-badge tone="neutral" :label="Reservations::SOURCES[$r->source] ?? $r->source" />
            </div>
            <p @class(['text-h4 font-semibold', 'text-error' => $owed > 0, 'text-ink-secondary' => $owed === 0])>
                {{ collect([$owed > 0 ? 'Awaiting payment' : null, $owed > 0 && $this->payLinkSent() ? 'pay link sent' : null, $r->customer?->name, $r->vehicleClass->displayName()])->filter()->join(' · ') }}
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            @if ($canEdit && $owed > 0 && ! in_array($r->status, [ReservationStatus::Cancelled, ReservationStatus::Closed], true))
                <x-filament::button size="xl" wire:click="payHere" icon="drc-arrow-right" icon-position="after">Take payment · {{ Money::format($owed) }}</x-filament::button>
            @elseif ($this->canStartPickup())
                <x-filament::button size="xl" wire:click="startPickup" icon="drc-arrow-right" icon-position="after">Start pickup</x-filament::button>
            @elseif ($r->status === ReservationStatus::CheckedOut)
                <x-filament::button size="xl" wire:click="startReturn" icon="drc-arrow-right" icon-position="after">Start return</x-filament::button>
            @endif
        </div>
    </div>

    {{-- Progress --}}
    <ol class="drc-card flex items-center gap-2 overflow-x-auto px-5 py-4" aria-label="Booking progress">
        @foreach ($this->steps() as $i => $step)
            <li class="flex items-center gap-2 {{ $i > 0 ? 'flex-1' : '' }}" @if ($step['state'] === 'current') aria-current="step" @endif>
                @if ($i > 0)<span aria-hidden="true" @class(['h-0.5 min-w-4 flex-1', 'bg-ink' => $step['state'] === 'done', 'bg-border' => $step['state'] !== 'done'])></span>@endif
                <span @class(['flex size-7 items-center justify-center rounded-full',
                    'bg-ink text-white' => $step['state'] === 'done',
                    'border-2 border-warning bg-warning-bg' => $step['state'] === 'current',
                    'bg-subtle' => $step['state'] === 'todo'])>
                    @if ($step['state'] === 'done')<x-filament::icon icon="drc-check" class="size-4" />@endif
                </span>
                <span @class(['whitespace-nowrap text-admin-body', 'font-medium text-ink' => $step['state'] === 'done', 'font-medium text-warning' => $step['state'] === 'current', 'text-ink-secondary' => $step['state'] === 'todo'])>
                    {{ $step['label'] }}<span class="sr-only">{{ $step['state'] === 'done' ? ' (done)' : ($step['state'] === 'current' ? ' (next)' : '') }}</span>
                </span>
            </li>
        @endforeach
    </ol>

    {{-- Take action --}}
    <div class="flex flex-wrap items-center gap-2.5">
        <p class="me-1 text-eyebrow font-semibold uppercase tracking-[0.12em] text-ink-secondary">Take action</p>
        <button type="button" class="{{ $act }}" wire:click="payHere" @disabled(! $canEdit || $owed === 0)><x-filament::icon icon="drc-payments" class="size-5" />Pay on this iPad</button>
        <button type="button" class="{{ $act }}" wire:click="sendPayLink" @disabled(! $canEdit || $owed === 0)><x-filament::icon icon="drc-agreements" class="size-5" />Send pay link</button>
        <button type="button" class="{{ $act }}" wire:click="sendDepositCardLink" @disabled(! $canEdit)><x-filament::icon icon="drc-payments" class="size-5" />Send deposit card link</button>
        @if ($this->cashEnabled())
            <button type="button" class="{{ $act }}" wire:click="recordCash" wire:confirm="Record {{ App\Support\Money::format($owed) }} in cash, the full amount owed?" @disabled(! $canEdit || $owed === 0)><x-filament::icon icon="drc-reports" class="size-5" />Record cash</button>
        @else
            <button type="button" class="{{ $act }}" disabled title="Card only: cash is off in rule 19"><x-filament::icon icon="drc-reports" class="size-5" />Record cash</button>
        @endif
        @if ($canEdit && ($rejected = $this->rejectedDriverQuote()))
            <button type="button" class="{{ $act }} text-error" wire:click="refundRejectedDriver" wire:confirm="Cancel this booking and refund {{ App\Support\Money::format($rejected->refundCents) }} (rule 24)? The deposit hold is released."><x-filament::icon icon="heroicon-o-x-mark" class="size-5" />Refund · driver not approved · {{ App\Support\Money::format($rejected->refundCents) }}</button>
        @endif
        <button type="button" class="{{ $act }}" wire:click="startPickup" @disabled(! $this->canStartPickup())><x-filament::icon icon="drc-car" class="size-5" />Start pickup</button>
        @can('refunds.create')
            <a href="{{ App\Filament\Pages\PaymentsDeposits::getUrl(['tab' => 'payments']) }}" class="{{ $act }}"><x-filament::icon icon="drc-arrow-right-ink" class="size-5" />Refund</a>
        @endcan
        @if ($canEdit && $this->canCancel())
            <button type="button" class="{{ $act }} text-error" x-on:click="$dispatch('open-modal', { id: 'cancel-booking' })"><x-filament::icon icon="heroicon-o-x-mark" class="size-5" />Cancel booking</button>
        @endif
    </div>

    {{-- Edit (QA BUG-08): staff changes, each re-priced and paid or refunded in full when saved. --}}
    @if ($canEdit)
        @php $field = 'h-11 rounded-lg border border-border-strong bg-surface px-3 text-admin-body text-ink'; $lbl = 'flex flex-col gap-1 text-label-m font-medium text-ink-secondary'; @endphp
        <details class="drc-card group px-5 py-4" @if ($errors->hasAny(['editPickup', 'editReturn', 'dates', 'chargeLabel', 'chargeAmount', 'noShow'])) open @endif>
            <summary class="flex cursor-pointer list-none items-center gap-2 text-admin-body font-semibold text-ink"><x-filament::icon icon="heroicon-o-pencil-square" class="size-5" />Edit<x-filament::icon icon="heroicon-o-chevron-down" class="size-4 transition group-open:rotate-180 motion-reduce:transition-none" /></summary>
            <div class="mt-4 grid gap-5 lg:grid-cols-2">
                <form wire:submit="changeDates" class="flex flex-col gap-2" aria-labelledby="edit-dates">
                    <h3 id="edit-dates" class="text-admin-body font-semibold text-ink">Change dates</h3>
                    <div class="flex flex-wrap gap-3">
                        <label class="{{ $lbl }}">Pickup<input type="datetime-local" wire:model="editPickup" class="{{ $field }}"></label>
                        <label class="{{ $lbl }}">Return<input type="datetime-local" wire:model="editReturn" class="{{ $field }}"></label>
                    </div>
                    @error('dates')<p class="text-admin-body text-error" role="alert">{{ $message }}</p>@enderror
                    <div class="flex flex-wrap gap-2">
                        <x-filament::button type="submit" color="gray">Save new dates</x-filament::button>
                        <x-filament::button type="button" color="gray" wire:click="extendTrip">Extend · keep pickup</x-filament::button>
                    </div>
                    <p class="text-label-s text-ink-secondary">Re-priced now. More is charged in full on the saved card; less is refunded.</p>
                </form>
                <form wire:submit="addCharge" class="flex flex-col gap-2" aria-labelledby="edit-charge">
                    <h3 id="edit-charge" class="text-admin-body font-semibold text-ink">Add charge</h3>
                    <div class="flex flex-wrap gap-3">
                        <label class="{{ $lbl }} min-w-48 flex-1">What for<input type="text" wire:model="chargeLabel" maxlength="200" class="{{ $field }}"></label>
                        <label class="{{ $lbl }} w-32">Amount ($)<input type="text" inputmode="decimal" wire:model="chargeAmount" class="{{ $field }}"></label>
                    </div>
                    @error('chargeLabel')<p class="text-admin-body text-error" role="alert">{{ $message }}</p>@enderror
                    @error('chargeAmount')<p class="text-admin-body text-error" role="alert">{{ $message }}</p>@enderror
                    <div><x-filament::button type="submit" color="gray">Add and charge the saved card</x-filament::button></div>
                </form>
                <div class="flex flex-wrap items-center gap-2 lg:col-span-2">
                    <button type="button" class="{{ $act }}" wire:click="resendConfirmation"><x-filament::icon icon="heroicon-o-envelope" class="size-5" />Resend confirmation</button>
                    <button type="button" class="{{ $act }} text-error" wire:click="markNoShow" wire:confirm="Mark this booking as a no-show? Rule 10's no-show refund is sent and the deposit hold is released." @disabled($r->status !== ReservationStatus::Confirmed || $r->pickup_at->isFuture())><x-filament::icon icon="heroicon-o-user-minus" class="size-5" />Mark no-show</button>
                    @error('noShow')<p class="text-admin-body text-error" role="alert">{{ $message }}</p>@enderror
                </div>
            </div>
        </details>
    @endif

    {{-- Pickup gate (QA BUG-02): what still stops the car leaving; the Owner may go ahead with a reason. --}}
    @php $pickupMissing = $this->pickupMissing(); @endphp
    @if ($pickupMissing !== [])
        <section class="drc-card flex flex-col gap-3 border-l-4 border-warning px-5 py-4" aria-labelledby="pickup-gate-title">
            <h2 id="pickup-gate-title" class="text-admin-body font-semibold text-ink">Not ready for pickup</h2>
            <ul class="flex flex-col gap-1 text-admin-body text-ink-secondary">
                @foreach ($pickupMissing as $key => $item)
                    @php
                        $agreementId = $key === 'agreement' ? $this->booking()->agreements()->where('status', '!=', \App\Domain\Agreements\AgreementStatus::Voided)->value('id') : null;
                        $fixLink = match (true) {
                            $key === 'paid' => ['Take payment', ReservationWorkspace::getUrl(['number' => $this->booking()->number, 'pay' => 1])],
                            str_starts_with($key, 'license:') => ['Check license', \App\Filament\Pages\DriverApproval::getUrl(['driver' => (int) substr($key, 8)])],
                            $key === 'agreement' && $agreementId !== null => ['Sign at the counter', \App\Filament\Pages\SignAtCounter::getUrl(['agreement' => $agreementId])],
                            default => null,
                        };
                    @endphp
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-1"><span class="flex items-center gap-2"><x-filament::icon icon="heroicon-o-x-circle" class="size-4 text-error" />{{ $item }}</span>
                        @if ($key === 'deposit' && $item === 'Deposit hold not placed yet')
                            <x-filament::button size="sm" color="gray" icon="drc-lock" wire:click="placeDeposit" wire:loading.attr="disabled">Place deposit hold</x-filament::button>
                        @elseif ($fixLink)
                            <a href="{{ $fixLink[1] }}" class="text-admin-body font-semibold text-gulf-deep hover:underline">{{ $fixLink[0] }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($this->canOverridePickup())
                <form wire:submit="startPickupAnyway" class="flex flex-col gap-2 border-t border-border pt-3">
                    <label for="override-reason" class="text-admin-body font-medium text-ink">Owner only: why does the pickup go ahead anyway?</label>
                    <textarea id="override-reason" wire:model="overrideReason" rows="2" maxlength="500" class="rounded-lg border border-border-strong bg-surface px-3 py-2 text-admin-body text-ink"></textarea>
                    @error('overrideReason')<p class="text-admin-body text-error" role="alert">{{ $message }}</p>@enderror
                    <div><x-filament::button type="submit" color="danger">Start pickup anyway</x-filament::button></div>
                </form>
            @endif
        </section>
    @endif

    {{-- Tabs --}}
    <nav class="-mb-2 overflow-x-auto border-b border-border" aria-label="Booking sections">
        <ul class="flex gap-4">
            @foreach (ReservationWorkspace::TABS as $key => $label)
                <li><button type="button" wire:click="$set('tab', '{{ $key }}')" @if ($tab === $key) aria-current="page" @endif
                    @class(['whitespace-nowrap border-b-2 pb-3 pt-1 text-label-l font-medium', 'border-ink text-ink' => $tab === $key, 'border-transparent text-ink-secondary hover:text-ink' => $tab !== $key])>{{ $label }}</button></li>
            @endforeach
        </ul>
    </nav>

    @if ($change)
        <section class="drc-card flex flex-wrap items-center gap-4 border-[1.5px] border-info p-5" aria-labelledby="chg">
            <div class="min-w-0 flex-1">
                <h2 id="chg" class="text-h4 font-semibold text-ink">Change requested online</h2>
                <p class="text-admin-body text-ink-secondary">
                    @if ($change->kind === 'dates')
                        New dates: {{ LocalTime::format(\Illuminate\Support\Carbon::parse($change->payload['pickup_at']), 'M j, g:i A') }} → {{ LocalTime::format(\Illuminate\Support\Carbon::parse($change->payload['return_at']), 'M j, g:i A') }}
                    @else
                        Extras or a driver added
                    @endif
                    · {{ $change->difference_cents >= 0 ? 'charge '.Money::format($change->difference_cents) : 'refund '.Money::format(-$change->difference_cents) }} (re-priced when approved)
                </p>
            </div>
            @if ($canEdit)
                <label for="decline-reason" class="sr-only">Reason to decline</label>
                <input id="decline-reason" type="text" wire:model="declineReason" placeholder="Reason to decline (optional)" class="h-11 w-56 rounded-full border-[1.5px] border-border-strong bg-surface px-4 text-label-m">
                <button type="button" class="{{ $act }}" wire:click="declineChange">Decline</button>
                <x-filament::button size="lg" wire:click="approveChange">Approve and charge</x-filament::button>
            @endif
        </section>
    @endif

    @switch($tab)
        @case('overview')
            <div class="grid grid-cols-[minmax(0,1fr)] items-start gap-5 xl:grid-cols-[minmax(0,1fr)_400px]">
                <div class="flex flex-col gap-5">
                    <section class="{{ $card }}" aria-labelledby="trip">
                        <div class="mb-2 flex items-center justify-between"><h2 id="trip" class="text-h4 font-semibold text-ink">Trip</h2></div>
                        <dl>
                            <div class="{{ $row }}"><dt class="text-ink-secondary">Dates</dt><dd>{{ LocalTime::format($r->pickup_at, 'M j, g:i A') }} → {{ LocalTime::format($r->return_at, 'M j, g:i A') }} · {{ $r->days }} {{ str('day')->plural($r->days) }}</dd></div>
                            <div class="{{ $row }}"><dt class="text-ink-secondary">Pickup</dt><dd>{{ $place($r->pickupLocation, $r->pickup_address) }}</dd></div>
                            <div class="{{ $row }}"><dt class="text-ink-secondary">Return</dt><dd>{{ $place($r->returnLocation, $r->return_address) }}</dd></div>
                            <div class="{{ $row }}"><dt class="text-ink-secondary">Car</dt><dd>{{ $r->vehicle?->label() ?? $r->vehicleClass->displayName() }}</dd></div>
                        </dl>
                    </section>
                    @include('filament.reservations.parts.payments', ['r' => $r, 'owed' => $owed])
                </div>
                <div class="flex flex-col gap-5">
                    @include('filament.reservations.parts.customer', ['r' => $r])
                    <section class="{{ $card }}" aria-labelledby="linked">
                        <div class="mb-2 flex items-center justify-between"><h2 id="linked" class="text-h4 font-semibold text-ink">Linked to this booking</h2>
                            <span class="text-label-s text-ink-secondary">{{ count($this->linked()) }} records</span></div>
                        <ul>
                            @foreach ($this->linked() as $link)
                                <li class="border-b border-border last:border-0">
                                    @php($tag = $link['url'] ? 'a' : 'div')
                                    <{{ $tag }} @if ($link['url']) href="{{ $link['url'] }}" @endif class="flex items-center gap-3 py-3 {{ $link['url'] ? 'hover:bg-subtle/60 focus-visible:outline-2 focus-visible:outline-gold' : '' }}">
                                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-subtle"><x-filament::icon :icon="$link['icon']" class="size-5 text-ink-secondary" /></span>
                                        <span class="min-w-0 flex-1"><span class="block text-admin-body font-medium text-ink">{{ $link['label'] }}</span><span class="block truncate text-label-s text-ink-secondary">{{ $link['sub'] }}</span></span>
                                        @if ($link['badge'])<x-status-badge :tone="$link['tone'] ?? 'neutral'" :label="$link['badge']" />@endif
                                        @if ($link['url'])<x-filament::icon icon="drc-chevron-right" class="size-5 shrink-0 text-ink-secondary" />@endif
                                    </{{ $tag }}>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                </div>
            </div>
            @break
        @case('payments')
            @include('filament.reservations.parts.payments', ['r' => $r, 'owed' => $owed])
            @break
        @case('customer')
            @include('filament.reservations.parts.customer', ['r' => $r])
            @break
        @case('activity')
            <section class="{{ $card }}" aria-labelledby="act-h">
                <h2 id="act-h" class="mb-2 text-h4 font-semibold text-ink">Activity</h2>
                <ul>
                    @forelse ($this->activity() as $a)
                        <li class="flex flex-wrap justify-between gap-3 border-b border-border py-3 last:border-0">
                            <span class="text-admin-body text-ink">{{ $a->description }}</span>
                            <span class="text-label-s text-ink-secondary">{{ $a->causer?->name ?? 'Online' }} · {{ LocalTime::format($a->created_at, 'M j, g:i A') }}</span>
                        </li>
                    @empty
                        <li class="py-3 text-admin-body text-ink-secondary">Nothing logged yet.</li>
                    @endforelse
                </ul>
            </section>
            @break
        @default
            @include('filament.reservations.parts.records', ['r' => $r, 'tab' => $tab])
    @endswitch

    {{-- Pay on this iPad --}}
    <x-filament::modal id="pay-here" width="xl">
        <x-slot name="heading">Take payment · {{ Money::format($owed) }}</x-slot>
        <x-slot name="description">The renter pays in full on this iPad. Card details go straight to Stripe.</x-slot>
        @if ($clientSecret)
            <div wire:key="pay-{{ $clientSecret }}" x-data="stripePayment" data-stripe-key="{{ $this->stripeKey() }}" data-client-secret="{{ $clientSecret }}"
                 data-return-url="{{ ReservationWorkspace::getUrl(['number' => $r->number]) }}" data-name="{{ $r->customer?->name }}" class="flex flex-col gap-4">
                <div wire:ignore><div x-ref="element" class="min-h-[220px]"></div></div>
                <p x-show="error" x-cloak class="rounded-2xl bg-error-bg px-4 py-3 text-label-m text-error" role="alert" x-text="error"></p>
                <x-filament::button size="xl" x-on:click="submit()" x-bind:disabled="busy">Charge {{ Money::format($owed) }}</x-filament::button>
            </div>
        @endif
    </x-filament::modal>

    {{-- Cancel booking --}}
    @if ($this->canCancel())
        @php($cq = $this->cancelQuote())
        <x-filament::modal id="cancel-booking" width="xl">
            <x-slot name="heading">Cancel booking · #{{ $r->number }}</x-slot>
            <div class="flex flex-col gap-4">
                @if ($cq->blocked)
                    <p class="text-admin-body text-ink">{{ $cq->blocked }}</p>
                @else
                    <dl class="flex flex-col gap-2 text-admin-body">
                        <div class="flex justify-between"><dt class="text-ink-secondary">Paid so far</dt><dd class="tabular-nums">{{ Money::format($cq->paidCents) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-secondary">Refund now</dt><dd class="font-semibold tabular-nums">{{ Money::format($cq->refundCents) }}</dd></div>
                    </dl>
                    @if ($cq->manualRefund && $cq->paidCents > 0)
                        <p class="rounded-2xl bg-warning-bg px-4 py-3 text-label-m text-ink">The cancellation refund rule (rule 10) is not set, so no refund goes automatically. Send one from Payments if one is due.</p>
                    @endif
                    <div class="flex flex-col gap-1.5">
                        <label for="cancel-reason" class="text-label-m font-medium text-ink">Reason</label>
                        <input id="cancel-reason" type="text" wire:model="cancelReason" class="h-12 rounded-2xl border-[1.5px] border-border-strong bg-surface px-4 text-admin-body" aria-describedby="cancel-reason-error">
                        @error('cancelReason')<p id="cancel-reason-error" class="text-label-s text-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <x-filament::button color="danger" size="lg" wire:click="cancelBooking">Cancel booking</x-filament::button>
                @endif
            </div>
        </x-filament::modal>
    @endif
</x-filament-panels::page>
