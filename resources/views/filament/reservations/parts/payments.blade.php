{{-- Figma A05 "Payments" card: every payment and refund on the booking, newest last, and what is left to pay. --}}
@php
    use App\Domain\Payments\PaymentStatus;
    use App\Support\LocalTime;
    use App\Support\Money;
    $payments = $r->payments()->where('purpose', '!=', 'deposit')->orderBy('id')->get();
    $refunds = $r->refunds()->orderBy('id')->get();
@endphp
<section class="drc-card p-5 lg:p-6" aria-labelledby="pays">
    <div class="mb-2 flex items-center justify-between"><h2 id="pays" class="text-h4 font-semibold text-ink">Payments</h2></div>
    <ul>
        @forelse ($payments as $p)
            <li class="flex flex-wrap items-center gap-3 border-b border-border py-3">
                <div class="min-w-0 flex-1">
                    <p class="text-admin-body text-ink">{{ $p->purposeLabel() }} · {{ $p->card_last4 ? ucfirst((string) $p->card_brand).' •• '.$p->card_last4 : 'Card' }}</p>
                    <p class="text-label-s text-ink-secondary">{{ LocalTime::format($p->paid_at ?? $p->created_at, 'M j, g:i A') }}</p>
                </div>
                <x-status-badge :tone="match ($p->status) { PaymentStatus::Succeeded => 'success', PaymentStatus::Pending => 'warning', PaymentStatus::Failed => 'error', default => 'neutral' }"
                    :label="match ($p->status) { PaymentStatus::Succeeded => 'Succeeded', PaymentStatus::Pending => 'Waiting', PaymentStatus::Failed => 'Failed', default => 'Canceled' }" />
                <span class="w-24 text-end text-admin-body tabular-nums text-ink">{{ Money::format($p->amount_cents) }}</span>
            </li>
        @empty
            <li class="border-b border-border py-3 text-admin-body text-ink-secondary">No payments yet.</li>
        @endforelse
        @foreach ($refunds as $rf)
            <li class="flex flex-wrap items-center gap-3 border-b border-border py-3">
                <div class="min-w-0 flex-1">
                    <p class="text-admin-body text-ink">Refund · {{ $rf->reason }}</p>
                    <p class="text-label-s text-ink-secondary">{{ LocalTime::format($rf->created_at, 'M j, g:i A') }}</p>
                </div>
                <x-status-badge tone="neutral" :label="$rf->status->label()" />
                <span class="w-24 text-end text-admin-body tabular-nums text-ink">−{{ Money::format($rf->amount_cents) }}</span>
            </li>
        @endforeach
    </ul>
    <div class="flex items-center justify-between pt-4">
        <p class="text-label-s text-ink-secondary">Total − payments + refunds</p>
        <p @class(['text-h4 font-semibold tabular-nums', 'text-error' => $owed > 0, 'text-ink' => $owed === 0])>{{ $owed > 0 ? Money::format($owed).' to pay' : 'Paid in full' }}</p>
    </div>
</section>
