{{-- Figma 336:876 "06 Cancel booking". --}}
@php use App\Support\Money; @endphp
<div class="mx-auto flex max-w-[1120px] flex-col gap-6">
    <div class="flex flex-col gap-2">
        @include('livewire.manage.parts.back', ['number' => $r->number])
        <h1 class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[48px]">Cancel your booking</h1>
        <p class="text-body-m text-ink-secondary">See your refund before you confirm.</p>
    </div>

    <div class="grid grid-cols-[minmax(0,1fr)] items-start gap-6 lg:grid-cols-[minmax(0,1fr)_400px]">
        <section class="flex flex-col gap-4 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6" aria-labelledby="m-refund">
            @if ($q->blocked)
                <div class="flex gap-3 rounded-2xl bg-info-bg px-4 py-3.5" role="status">
                    <x-site-info class="mt-0.5 size-5 shrink-0 text-info" aria-hidden="true" />
                    <p id="m-refund" class="text-body-s text-ink"><span class="block font-medium text-info">Call us to cancel</span>{{ $q->blocked }}</p>
                </div>
                @if ($business->phone())
                    <x-site::button :href="'tel:'.$business->phoneE164()" icon="phone" class="w-fit">Call {{ $business->phone() }}</x-site::button>
                @endif
            @else
                <div class="flex items-center gap-4 rounded-2xl bg-brand-soft p-4">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-surface text-gulf-deep"><x-site-receipt class="size-5" aria-hidden="true" /></span>
                    <div class="min-w-0">
                        <p class="text-label-s font-medium text-ink-secondary">Your refund</p>
                        <p id="m-refund" class="text-h3 font-semibold text-ink">{{ Money::format($q->refundCents) }}{{ $q->refundCents > 0 ? ' back to '.($card?->label() ?? 'your card') : '' }}</p>
                    </div>
                </div>
                <dl class="flex flex-col gap-2.5 text-body-s">
                    <div class="flex justify-between gap-3"><dt class="text-ink-secondary">Paid so far</dt><dd class="font-medium tabular-nums text-ink">{{ Money::format($q->paidCents) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-secondary">Cancellation fee (per policy)</dt><dd class="font-medium tabular-nums text-ink">{{ Money::format($q->feeCents) }}</dd></div>
                </dl>
                <div class="flex items-end justify-between gap-3 border-t border-border pt-4">
                    <p class="text-label-l font-semibold text-ink">Refund</p>
                    <p class="text-[32px] font-semibold leading-9 tracking-[-0.02em] tabular-nums text-ink">{{ Money::format($q->refundCents) }}</p>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="m-reason" class="text-label-s font-medium text-ink">Reason <span class="text-ink-secondary">(optional)</span></label>
                    <div class="relative">
                        <x-site-info class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-gulf-deep" aria-hidden="true" />
                        <select id="m-reason" wire:model="reason" class="h-[52px] w-full appearance-none rounded-2xl border-[1.5px] border-border-strong bg-surface pl-12 pr-10 text-body-m text-ink focus:border-gulf">
                            <option value="">Choose a reason</option>
                            @foreach (\App\Livewire\Manage\CancelBooking::REASONS as $reason)<option>{{ $reason }}</option>@endforeach
                        </select>
                        <x-site-chevron-right class="pointer-events-none absolute right-4 top-1/2 size-5 -translate-y-1/2 rotate-90 text-ink-secondary" aria-hidden="true" />
                    </div>
                </div>
                @if ($q->refundCents > 0)<p class="text-caption text-ink-secondary">Refunds usually reach your card in 5 to 10 business days.</p>@endif
                @error('cancel')<p class="drc-error rounded-2xl bg-error-bg px-4 py-3 text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
                <div class="flex flex-wrap items-center gap-4 pt-1">
                    <button type="button" wire:click="cancel" wire:loading.attr="disabled" wire:confirm="Cancel booking {{ $r->number }}? This cannot be undone." class="drc-press inline-flex h-12 items-center rounded-full bg-red px-6 text-button-m font-semibold text-white hover:opacity-90 disabled:opacity-50">Cancel booking</button>
                    <a href="{{ route('manage.dashboard', $r->number) }}" class="rounded-md px-2 py-1 text-button-m font-semibold text-gulf-deep hover:underline">Keep my booking</a>
                </div>
            @endif
        </section>

        <aside class="flex flex-col gap-4">
            @if (in_array($r->status, [\App\Domain\Reservations\ReservationStatus::Confirmed], true))
                <a href="{{ route('manage.dates', $r->number) }}" class="flex gap-3 rounded-[24px] bg-info-bg p-4 transition-colors hover:bg-info-bg/70">
                    <x-site-info class="mt-0.5 size-5 shrink-0 text-info" aria-hidden="true" />
                    <span class="text-body-s text-ink"><span class="block font-medium text-info">Rather change dates?</span>You can move your trip instead of cancelling{{ $business->phone() ? '. Or call anytime: '.$business->phone() : '' }}.</span>
                </a>
            @endif
            <div class="flex gap-3 rounded-[24px] bg-subtle p-4">
                <x-site-file class="mt-0.5 size-5 shrink-0 text-ink-secondary" aria-hidden="true" />
                <p class="text-body-s text-ink"><span class="block font-medium">Cancellation policy</span>
                    @if (is_int($freeHours))
                        Free cancellation up to {{ $freeHours }} hours before pickup. After that, the fee above applies. <a href="{{ route('legal', 'cancellation') }}" class="font-medium text-gulf-deep underline underline-offset-2">Read the policy</a>
                    @else
                        The refund depends on how early you cancel. <a href="{{ route('legal', 'cancellation') }}" class="font-medium text-gulf-deep underline underline-offset-2">Read the policy</a>
                        <x-policy-label variant="policy_pending" />
                    @endif
                </p>
            </div>
        </aside>
    </div>
</div>
