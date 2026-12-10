{{-- Doc · Invoice & payment receipt (Figma 430:1258). Lists every payment with brand and last 4. --}}
@php($payments = $f->payments())
@php($last = $payments->last())
<x-pdf::layout :business="$business" :title="$kind->title()" :meta="$number.' · #'.$r->number.' · '.\App\Support\LocalTime::format($issuedAt, 'M j, Y')">
    @if ($f->balance() === 0 && $payments->isNotEmpty())
        <x-pdf::parts.hero eyebrow="Payment received" :big="\App\Support\Money::format($f->paid())"
            :sub="'Paid in full'.($last?->paid_at ? ' on '.\App\Support\LocalTime::format($last->paid_at, 'M j, Y') : '').' · '.$f->cardLine()" pill="Paid" />
    @else
        <x-pdf::parts.hero eyebrow="Balance due" :big="\App\Support\Money::format($f->balance())"
            :sub="$payments->isEmpty() ? 'Nothing paid yet.' : 'Paid so far: '.\App\Support\Money::format($f->paid())" pill="Awaiting payment" tone="warn" />
    @endif

    @include('pdf.parts.parties')

    <div style="position: relative">
        @include('pdf.parts.items', ['showPayments' => true])
        @if ($f->balance() === 0 && $last)
            <div class="stamp" style="left: 250pt; top: 70pt">
                <div class="word">PAID</div>
                <div class="sub">{{ $last->paid_at ? \App\Support\LocalTime::format($last->paid_at, 'M j, Y') : '' }} · {{ \App\Domain\Documents\DocumentFacts::card($last->card_brand, $last->card_last4) }}</div>
            </div>
        @endif
    </div>

    <div class="note">
        <div class="label">Payment</div>
        <div class="lines ink2">
            @forelse ($payments as $p)
                <div>Card: {{ \App\Domain\Documents\DocumentFacts::card($p->card_brand, $p->card_last4) }}@if ($p->stripe_payment_intent_id) · Stripe {{ substr($p->stripe_payment_intent_id, 0, 5) }}…{{ substr($p->stripe_payment_intent_id, -4) }}@endif</div>
            @empty
                <div>No payment yet.</div>
            @endforelse
            <div>We never see or store your full card number.</div>
        </div>
    </div>
    <div class="ink2 small">Deposit hold is not part of this invoice. It gets its own receipt at pickup.</div>
</x-pdf::layout>
