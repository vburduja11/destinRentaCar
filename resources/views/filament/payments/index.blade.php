{{-- Figma A12 "Payments & deposits — deposits held" (396:4521). --}}
@php
    use App\Domain\Deposits\DepositStatus;
    use App\Filament\Pages\PaymentsDeposits;
    use App\Support\LocalTime;
    use App\Support\Money;
    $counts = $this->counts();
    $canSettle = auth()->user()?->can('deposits.settle');
    $canRelease = auth()->user()?->can('deposits.release');
    $canRefund = auth()->user()?->can('refunds.create');
    $th = 'px-5 py-3 text-eyebrow font-semibold uppercase tracking-[0.12em] text-ink-secondary';
    $td = 'px-5 py-[13px] text-admin-body text-ink';
    $small = 'inline-flex h-9 items-center rounded-full border-[1.5px] border-border-strong bg-surface px-3.5 text-label-s font-medium text-ink hover:bg-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold disabled:opacity-50';
@endphp
<x-filament-panels::page>
    <div class="-mt-2 flex">
        <div class="flex flex-wrap gap-1 rounded-full bg-subtle p-1" role="tablist" aria-label="Money lists">
            @foreach (PaymentsDeposits::TABS as $key => $label)
                @php($on = $tab === $key)
                <button type="button" role="tab" aria-selected="{{ $on ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')"
                    @class(['flex items-center gap-1.5 rounded-full px-4 py-2.5 text-label-m font-medium', 'bg-surface text-ink shadow-sm' => $on, 'text-ink-secondary hover:text-ink' => ! $on])>
                    {{ $label }}
                    @if ($counts[$key] > 0)
                        <span @class(['rounded-full px-[7px] py-px text-caption font-medium', 'bg-brand-soft text-gulf-deep' => $on, 'bg-surface text-ink-muted' => ! $on])>{{ $counts[$key] }}</span>
                    @endif
                </button>
            @endforeach
        </div>
    </div>

    @switch($tab)
        @case('deposits')
            @php($toPlace = $this->toPlace())
            @if ($toPlace->isNotEmpty())
                <section class="drc-card overflow-hidden" aria-labelledby="to-place">
                    <h2 id="to-place" class="px-5 pt-5 text-h4 font-semibold text-ink">Place at pickup today</h2>
                    <p class="px-5 pt-1 text-label-s text-ink-secondary">The hold goes on the card saved at booking. If the bank asks, the renter confirms on this iPad.</p>
                    <ul class="mt-3">
                        @foreach ($toPlace as $r)
                            <li wire:key="place-{{ $r->id }}" class="flex flex-wrap items-center gap-4 border-t border-border px-5 py-4">
                                <div class="min-w-0 flex-1">
                                    <p class="text-admin-body font-medium text-ink"><x-booking-link :number="$r->number" /> · {{ $r->customer?->name }}</p>
                                    <p class="text-label-s text-ink-secondary">Pickup {{ LocalTime::format($r->pickup_at, 'M j, g:i A') }}</p>
                                </div>
                                <x-filament::button size="lg" wire:click="placeDeposit({{ $r->id }})" icon="drc-lock">Place deposit</x-filament::button>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @php($held = $this->held())
            <section class="drc-card overflow-hidden" aria-label="Deposits held">
                @if ($held->isEmpty())
                    <p class="px-5 py-8 text-center text-admin-body text-ink-secondary">No deposits on hold right now.</p>
                @else
                    <table class="w-full text-left">
                        <thead class="bg-subtle"><tr>
                            <th scope="col" class="{{ $th }}">Booking</th><th scope="col" class="{{ $th }}">Customer</th><th scope="col" class="{{ $th }}">Card</th>
                            <th scope="col" class="{{ $th }}">Hold</th><th scope="col" class="{{ $th }}">Expires</th><th scope="col" class="{{ $th }}">Actions</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($held as $d)
                                <tr wire:key="held-{{ $d->id }}" class="border-t border-border">
                                    <td class="{{ $td }} font-medium"><x-booking-link :number="$d->reservation->number" /></td>
                                    <td class="{{ $td }} text-ink-secondary">{{ $d->reservation->customer?->name }}</td>
                                    <td class="{{ $td }} text-ink-secondary">{{ $this->cardLine($d) }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ Money::format($d->amount_cents) }}</td>
                                    <td class="{{ $td }}">
                                        @if ($d->status === DepositStatus::NeedsAction)
                                            <x-status-badge tone="warning" label="Renter to confirm" />
                                        @elseif ($d->expiresIn())
                                            <x-status-badge :tone="$d->expiryTone()" :label="$d->expiresIn()" />
                                        @endif
                                    </td>
                                    <td class="{{ $td }}">
                                        <div class="flex flex-wrap gap-2">
                                            @if ($d->status === DepositStatus::NeedsAction)
                                                <div x-data="depositAuth(@js($this->stripeKey()), @js($d->client_secret), {{ $d->id }})" class="flex flex-col gap-1">
                                                    <button type="button" x-on:click="start()" :disabled="busy" class="{{ $small }}">Confirm on this iPad</button>
                                                    <p x-show="error" x-text="error" class="text-label-s text-error" role="alert"></p>
                                                </div>
                                            @else
                                                @if ($canSettle)
                                                    <button type="button" wire:click="openCapture({{ $d->id }})" class="{{ $small }}">Capture</button>
                                                @endif
                                                @if ($canRelease)
                                                    <button type="button" wire:click="release({{ $d->id }})" wire:confirm="Release the whole hold of {{ Money::format($d->amount_cents) }}?" class="{{ $small }}">Release</button>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            @php($settled = $this->settledDeposits())
            @if ($settled->isNotEmpty())
                <section class="drc-card overflow-hidden" aria-labelledby="settled">
                    <h2 id="settled" class="px-5 pt-5 text-h4 font-semibold text-ink">Settled</h2>
                    <table class="mt-3 w-full text-left">
                        <thead class="bg-subtle"><tr>
                            <th scope="col" class="{{ $th }}">Booking</th><th scope="col" class="{{ $th }}">Hold</th><th scope="col" class="{{ $th }}">Kept</th>
                            <th scope="col" class="{{ $th }}">Released</th><th scope="col" class="{{ $th }}">Reason</th><th scope="col" class="{{ $th }}">When</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($settled as $d)
                                <tr wire:key="settled-{{ $d->id }}" class="border-t border-border">
                                    <td class="{{ $td }} font-medium"><x-booking-link :number="$d->reservation->number" /></td>
                                    <td class="{{ $td }} tabular-nums">{{ Money::format($d->amount_cents) }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ Money::format($d->kept_cents) }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ Money::format($d->amount_cents - $d->kept_cents) }}</td>
                                    <td class="{{ $td }} text-ink-secondary">{{ $d->settle_reason }}</td>
                                    <td class="{{ $td }} text-ink-secondary">{{ $d->settled_at ? LocalTime::format($d->settled_at, 'M j, g:i A') : '—' }}{{ $d->settler ? ' · '.$d->settler->name : '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @endif
            @break

        @case('payments')
            @php($payments = $this->payments())
            <section class="drc-card overflow-hidden" aria-label="Payments">
                @if ($payments->isEmpty())
                    <p class="px-5 py-8 text-center text-admin-body text-ink-secondary">No payments yet.</p>
                @else
                    <table class="w-full text-left">
                        <thead class="bg-subtle"><tr>
                            <th scope="col" class="{{ $th }}">Booking</th><th scope="col" class="{{ $th }}">Customer</th><th scope="col" class="{{ $th }}">For</th>
                            <th scope="col" class="{{ $th }}">Card</th><th scope="col" class="{{ $th }}">Amount</th><th scope="col" class="{{ $th }}">Paid</th><th scope="col" class="{{ $th }}">Actions</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($payments as $p)
                                @php($refunded = $p->refunds->filter(fn ($r) => $r->status->counts())->sum('amount_cents'))
                                <tr wire:key="pay-{{ $p->id }}" class="border-t border-border">
                                    <td class="{{ $td }} font-medium">{{ $p->reservation ? '#'.$p->reservation->number : '—' }}</td>
                                    <td class="{{ $td }} text-ink-secondary">{{ $p->reservation?->customer?->name ?? $p->customer?->name }}</td>
                                    <td class="{{ $td }} text-ink-secondary">{{ $p->purposeLabel() }}</td>
                                    <td class="{{ $td }} text-ink-secondary">{{ $this->cardLine($p) }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ Money::format($p->amount_cents) }}@if ($refunded > 0)<span class="block text-label-s text-ink-secondary">{{ Money::format($refunded) }} refunded</span>@endif</td>
                                    <td class="{{ $td }} text-ink-secondary">@if ($p->status->value === 'pending')<x-status-badge tone="warning" label="Processing" />@else{{ LocalTime::format($p->paid_at, 'M j, g:i A') }}@endif</td>
                                    <td class="{{ $td }}">
                                        @if ($canRefund && app(\App\Domain\Deposits\Refunds::class)->refundable($p) > 0)
                                            <button type="button" wire:click="openRefund({{ $p->id }})" class="{{ $small }}">Refund</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
            @break

        @case('refunds')
            @php($toSend = PaymentsDeposits::toSend()->with('hold')->get())
            @if ($toSend->isNotEmpty())
                <section class="drc-card overflow-hidden" aria-labelledby="to-send">
                    <h2 id="to-send" class="px-5 pt-5 text-h4 font-semibold text-ink">Refunds to send</h2>
                    <p class="px-5 pt-1 text-label-s text-ink-secondary">Paid after the hold ended and the car was taken.</p>
                    <ul class="mt-3">
                        @foreach ($toSend as $p)
                            <li wire:key="send-{{ $p->id }}" class="flex flex-wrap items-center gap-4 border-t border-border px-5 py-4">
                                <div class="min-w-0 flex-1">
                                    <p class="text-admin-body font-medium text-ink">#{{ $p->hold?->booking_number }} · {{ Money::format($p->amount_cents) }}</p>
                                    <p class="text-label-s text-ink-secondary">{{ $this->cardLine($p) }} · paid {{ LocalTime::format($p->paid_at, 'M j, g:i A') }}</p>
                                </div>
                                @if ($canRefund)<x-filament::button size="lg" wire:click="openRefund({{ $p->id }})">Refund</x-filament::button>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @php($refunds = $this->refunds())
            <section class="drc-card overflow-hidden" aria-label="Refunds">
                @if ($refunds->isEmpty())
                    <p class="px-5 py-8 text-center text-admin-body text-ink-secondary">No refunds yet.</p>
                @else
                    <table class="w-full text-left">
                        <thead class="bg-subtle"><tr>
                            <th scope="col" class="{{ $th }}">Booking</th><th scope="col" class="{{ $th }}">Amount</th><th scope="col" class="{{ $th }}">Reason</th>
                            <th scope="col" class="{{ $th }}">Status</th><th scope="col" class="{{ $th }}">By</th><th scope="col" class="{{ $th }}">When</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($refunds as $r)
                                <tr wire:key="refund-{{ $r->id }}" class="border-t border-border">
                                    <td class="{{ $td }} font-medium">{{ $r->reservation ? '#'.$r->reservation->number : '—' }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ Money::format($r->amount_cents) }}</td>
                                    <td class="{{ $td }} text-ink-secondary">{{ $r->reason }}@if ($r->failure_reason)<span class="block text-label-s text-error">{{ str($r->failure_reason)->replace('_', ' ')->ucfirst() }}</span>@endif</td>
                                    <td class="{{ $td }}"><x-status-badge :tone="$r->status->tone()" :label="$r->status->label()" /></td>
                                    <td class="{{ $td }} text-ink-secondary">{{ $r->creator?->name ?? '—' }}</td>
                                    <td class="{{ $td }} text-ink-secondary">{{ LocalTime::format($r->created_at, 'M j, g:i A') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
            @break

        @case('failed')
            @php($failed = $this->failed())
            @php($failedHolds = $this->failedDeposits())
            <section class="drc-card overflow-hidden" aria-label="Failed">
                @if ($failed->isEmpty() && $failedHolds->isEmpty())
                    <p class="px-5 py-8 text-center text-admin-body text-ink-secondary">Nothing failed.</p>
                @else
                    <table class="w-full text-left">
                        <thead class="bg-subtle"><tr>
                            <th scope="col" class="{{ $th }}">Booking</th><th scope="col" class="{{ $th }}">Customer</th><th scope="col" class="{{ $th }}">What</th>
                            <th scope="col" class="{{ $th }}">Amount</th><th scope="col" class="{{ $th }}">Why</th><th scope="col" class="{{ $th }}">When</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($failed as $p)
                                <tr wire:key="failed-pay-{{ $p->id }}" class="border-t border-border">
                                    <td class="{{ $td }} font-medium"><x-booking-link :number="$p->reservation?->number" /></td>
                                    <td class="{{ $td }} text-ink-secondary">{{ $p->reservation?->customer?->name }}</td>
                                    <td class="{{ $td }} text-ink-secondary">{{ $p->purposeLabel() }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ Money::format($p->amount_cents) }}</td>
                                    <td class="{{ $td }}"><x-status-badge tone="error" :label="str($p->failure_code ?? 'declined')->replace('_', ' ')->ucfirst()" /></td>
                                    <td class="{{ $td }} text-ink-secondary">{{ LocalTime::format($p->created_at, 'M j, g:i A') }}</td>
                                </tr>
                            @endforeach
                            @foreach ($failedHolds as $d)
                                <tr wire:key="failed-hold-{{ $d->id }}" class="border-t border-border">
                                    <td class="{{ $td }} font-medium"><x-booking-link :number="$d->reservation->number" /></td>
                                    <td class="{{ $td }} text-ink-secondary">{{ $d->reservation->customer?->name }}</td>
                                    <td class="{{ $td }} text-ink-secondary">Deposit hold</td>
                                    <td class="{{ $td }} tabular-nums">{{ Money::format($d->amount_cents) }}</td>
                                    <td class="{{ $td }}"><x-status-badge tone="error" :label="$d->status === DepositStatus::Expired ? 'Expired' : str($d->failure_code ?? 'declined')->replace('_', ' ')->ucfirst()->limit(40)" /></td>
                                    <td class="{{ $td }} text-ink-secondary">{{ LocalTime::format($d->updated_at, 'M j, g:i A') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
            @break
    @endswitch

    {{-- Figma A12 dialog: "Capture deposit · #DRC-10460". --}}
    <x-filament::modal id="capture-deposit" width="xl">
        @php($cd = $this->captureDeposit())
        @if ($cd)
            <div class="flex items-start gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-warning-bg text-warning"><x-filament::icon icon="drc-lock" class="size-5" /></span>
                <div>
                    <h2 class="text-h4 font-semibold text-ink">Capture deposit · #{{ $cd->reservation->number }}</h2>
                    <p class="text-label-s text-ink-secondary">Hold {{ Money::format($cd->amount_cents) }} on {{ $this->cardLine($cd) }}{{ $cd->expiresIn() ? ' · expires '.lcfirst($cd->expiresIn()) : '' }}</p>
                </div>
            </div>
            <div class="flex gap-2" role="radiogroup" aria-label="How much to keep">
                @foreach (['part' => 'Part of it', 'all' => 'All of it'] as $mode => $label)
                    <button type="button" role="radio" aria-checked="{{ $captureMode === $mode ? 'true' : 'false' }}" wire:click="$set('captureMode', '{{ $mode }}')"
                        @class(['h-[42px] rounded-full border-[1.5px] px-4 text-label-m font-medium', 'border-gulf-deep bg-brand-soft text-gulf-deep' => $captureMode === $mode, 'border-border-strong bg-surface text-ink' => $captureMode !== $mode])>{{ $label }}</button>
                @endforeach
            </div>
            @if ($captureMode === 'part')
                <label class="flex flex-col gap-1.5">
                    <span class="text-label-m font-medium text-ink">Amount to capture</span>
                    <input type="text" inputmode="decimal" wire:model.live.debounce.300ms="captureAmount" placeholder="$0.00" class="h-12 rounded-[14px] border-[1.5px] border-border-strong bg-surface px-4 text-admin-body text-ink focus:border-ink focus:outline-none">
                </label>
                @error('captureAmount')<p class="text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
            @endif
            <label class="flex flex-col gap-1.5">
                <span class="text-label-m font-medium text-ink">Reason (required)</span>
                <input type="text" wire:model="captureReason" placeholder="New scratch, front bumper · return inspection" class="h-12 rounded-[14px] border-[1.5px] border-border-strong bg-surface px-4 text-admin-body text-ink focus:border-ink focus:outline-none">
            </label>
            @error('captureReason')<p class="text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
            <p class="text-label-s text-ink-secondary">The rest of the hold is released automatically.</p>
            @php($toKeep = $captureMode === 'all' ? $cd->amount_cents : Money::parse($captureAmount))
            <x-slot name="footerActions">
                <div class="flex w-full items-center justify-end gap-4">
                    <button type="button" x-on:click="$dispatch('close-modal', { id: 'capture-deposit' })" class="text-button-m font-semibold text-gulf-deep hover:underline">Cancel</button>
                    <x-filament::button size="xl" wire:click="capture">Capture {{ $toKeep ? Money::format($toKeep) : '' }}</x-filament::button>
                </div>
            </x-slot>
        @endif
    </x-filament::modal>

    <x-filament::modal id="refund-payment" width="xl">
        @php($rp = $this->refundPayment())
        @if ($rp)
            <div>
                <h2 class="text-h4 font-semibold text-ink">Refund · {{ $rp->reservation ? '#'.$rp->reservation->number : Money::format($rp->amount_cents) }}</h2>
                <p class="text-label-s text-ink-secondary">{{ $rp->purposeLabel() }} {{ Money::format($rp->amount_cents) }} on {{ $this->cardLine($rp) }}. Up to {{ Money::format(app(\App\Domain\Deposits\Refunds::class)->refundable($rp)) }} can go back.</p>
            </div>
            <label class="flex flex-col gap-1.5">
                <span class="text-label-m font-medium text-ink">Amount to refund</span>
                <input type="text" inputmode="decimal" wire:model="refundAmount" class="h-12 rounded-[14px] border-[1.5px] border-border-strong bg-surface px-4 text-admin-body text-ink focus:border-ink focus:outline-none">
            </label>
            @error('refundAmount')<p class="text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
            <label class="flex flex-col gap-1.5">
                <span class="text-label-m font-medium text-ink">Reason (required)</span>
                <input type="text" wire:model="refundReason" class="h-12 rounded-[14px] border-[1.5px] border-border-strong bg-surface px-4 text-admin-body text-ink focus:border-ink focus:outline-none">
            </label>
            @error('refundReason')<p class="text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
            <p class="text-label-s text-ink-secondary">Banks take 5–10 business days to show it on the card.</p>
            <x-slot name="footerActions">
                <div class="flex w-full items-center justify-end gap-4">
                    <button type="button" x-on:click="$dispatch('close-modal', { id: 'refund-payment' })" class="text-button-m font-semibold text-gulf-deep hover:underline">Cancel</button>
                    <x-filament::button size="xl" wire:click="refund">Send refund</x-filament::button>
                </div>
            </x-slot>
        @endif
    </x-filament::modal>
</x-filament-panels::page>
