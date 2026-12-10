{{-- Doc · Refund receipt (Figma 430:1711). Refunds go back to the card that paid. --}}
@php
    use App\Support\LocalTime;
    use App\Support\Money;
    $refund = $source instanceof \App\Models\Refund ? $source : $r->refunds()->latest('id')->first();
    $refund?->loadMissing('payment');
    $card = \App\Domain\Documents\DocumentFacts::card($refund?->payment?->card_brand, $refund?->payment?->card_last4);
    $when = $refund?->refunded_at ?? $refund?->created_at ?? $issuedAt;
@endphp
<x-pdf::layout :business="$business" :title="$kind->title()" :meta="$number.' · #'.$r->number.' · '.LocalTime::format($when, 'M j, Y')">
    <x-pdf::parts.hero eyebrow="Refund issued" :big="Money::format($refund?->amount_cents ?? 0)"
        :sub="'To '.$card.' on '.LocalTime::format($when, 'M j, Y').'. Reason: '.($refund?->reason ?? '—').'.'" pill="Refunded" tone="info" />
    @include('pdf.parts.parties')
    <table class="items">
        <tr><th>Item</th><th style="width: 34%">Detail</th><th class="r" style="width: 18%">Amount</th></tr>
        <tr><td>{{ $refund?->reason ?? 'Refund' }}</td><td class="ink2">{{ $card }}@if ($refund?->stripe_refund_id) · {{ substr($refund->stripe_refund_id, 0, 3) }}…{{ substr($refund->stripe_refund_id, -4) }}@endif</td><td class="r">{{ Money::format($refund?->amount_cents ?? 0) }}</td></tr>
        <tr class="total"><td>Refunded</td><td></td><td class="r" style="font-size: 9.5pt">{{ Money::format($refund?->amount_cents ?? 0) }}</td></tr>
    </table>
    <div class="note">
        <div class="label">Your booking now</div>
        <div class="lines ink2">
            <div>Total: {{ Money::format($r->total_cents) }} · Paid: {{ Money::format($f->paidIn()) }} · Refunded: {{ Money::format($f->refunded()) }} · Balance: {{ Money::format($f->balance()) }}</div>
            <div>Refunds go back to the card that paid. When it shows on your statement depends on your bank.</div>
        </div>
    </div>
</x-pdf::layout>
