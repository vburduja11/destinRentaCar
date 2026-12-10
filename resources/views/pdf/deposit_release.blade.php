{{-- Doc · Deposit release notice (Figma 430:1625): amount kept with reasons, amount released. --}}
@php
    use App\Support\LocalTime;
    use App\Support\Money;
    $deposit = $source instanceof \App\Models\Deposit ? $source : $r->deposits()->where('status', '!=', \App\Domain\Deposits\DepositStatus::Replaced)->latest('attempt')->first();
    $kept = (int) ($deposit?->kept_cents ?? 0);
    $released = max(0, (int) ($deposit?->amount_cents ?? 0) - $kept);
    $card = \App\Domain\Documents\DocumentFacts::card($deposit?->card_brand, $deposit?->card_last4);
@endphp
<x-pdf::layout :business="$business" :title="$kind->title()" :meta="'#'.$r->number.' · '.LocalTime::format($deposit?->settled_at ?? $issuedAt, 'M j, Y')">
    <x-pdf::parts.hero eyebrow="Hold released" :big="Money::format($released)"
        :sub="'Released to '.$card.($deposit?->settled_at ? ' on '.LocalTime::format($deposit->settled_at, 'M j, Y \a\t g:i A') : '').'.'" pill="Released" />
    @include('pdf.parts.parties')
    <table class="items">
        <tr><th>Item</th><th style="width: 34%">Detail</th><th class="r" style="width: 18%">Amount</th></tr>
        <tr><td>Deposit hold placed</td><td class="ink2">{{ $deposit?->placed_at ? LocalTime::format($deposit->placed_at, 'M j · g:i A') : '' }}</td><td class="r">{{ Money::format($deposit?->amount_cents ?? 0) }}</td></tr>
        <tr><td>Kept for additional charges</td><td class="ink2">{{ $kept > 0 ? ($deposit?->settle_reason ?: 'INV-'.$f->digits().'-2') : 'Nothing kept' }}</td><td class="r">−{{ Money::format($kept) }}</td></tr>
        <tr class="total"><td>Released to you</td><td></td><td class="r">{{ Money::format($released) }}</td></tr>
    </table>
    <div class="note">
        <div class="label">When you see it</div>
        <div class="lines ink2">
            <div>A release is not a refund: the hold simply drops off. When your available balance updates depends on your bank.</div>
            <div>No charges? The whole hold is released and this notice shows $0.00 kept.</div>
        </div>
    </div>
    <div class="ink2 small">Thanks for renting with {{ $business->name() }}.</div>
</x-pdf::layout>
