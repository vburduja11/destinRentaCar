{{-- Doc · Deposit hold receipt (Figma 430:1377). A hold, not a charge. --}}
@php
    use App\Domain\Documents\DocumentFacts;
    use App\Support\LocalTime;
    use App\Support\Money;
    $deposit = $source instanceof \App\Models\Deposit ? $source : $r->deposits()->latest('attempt')->first();
    $card = DocumentFacts::card($deposit?->card_brand, $deposit?->card_last4);
@endphp
<x-pdf::layout :business="$business" :title="$kind->title()" :meta="'#'.$r->number.' · '.LocalTime::format($deposit?->placed_at ?? $issuedAt, 'M j, Y · g:i A')">
    <x-pdf::parts.hero eyebrow="Hold placed · not a charge" :big="Money::format($deposit?->amount_cents ?? 0)"
        :sub="'On '.$card.' at pickup. Your bank shows it as pending.'" pill="Hold" tone="info" />
    @include('pdf.parts.parties')
    <table class="items">
        <tr><th>Item</th><th style="width: 34%">Detail</th><th class="r" style="width: 18%">Amount</th></tr>
        <tr><td>Deposit hold</td><td class="ink2">{{ $deposit?->placed_at ? 'Placed '.LocalTime::format($deposit->placed_at, 'M j · g:i A') : 'Not placed yet' }}</td><td class="r">{{ Money::format($deposit?->amount_cents ?? 0) }}</td></tr>
        <tr class="total"><td>Charged today</td><td></td><td class="r">$0.00</td></tr>
    </table>
    <div class="note">
        <div class="label">What happens next</div>
        <div class="lines ink2">
            <div>After you return the car, staff compare the inspections. We release the hold, or keep part of it only for charges under agreement term 4 (fuel, miles, damage, tolls, cleaning), and email you a release notice.</div>
            <div>If the rental runs past the time a card hold can last, we place a new hold and tell you first.</div>
            <div>When the money shows as available again depends on your bank.</div>
        </div>
    </div>
</x-pdf::layout>
