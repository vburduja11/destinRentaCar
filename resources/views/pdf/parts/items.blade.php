{{-- Item / Detail / Amount table: the trip as priced, tax, total, payments and balance. --}}
<table class="items">
    <tr><th>Item</th><th style="width: 34%">Detail</th><th class="r" style="width: 18%">Amount</th></tr>
    @foreach ($f->lines() as $line)
        <tr><td>{{ $line['label'] }}</td><td class="ink2">{{ $line['detail'] }}</td><td class="r">{{ \App\Support\Money::format($line['amount']) }}</td></tr>
    @endforeach
    <tr><td>Subtotal</td><td></td><td class="r">{{ \App\Support\Money::format($f->subtotal()) }}</td></tr>
    <tr><td>Sales tax</td><td class="ink2">{{ $taxNote ?? $f->taxRate() }}</td><td class="r">{{ \App\Support\Money::format($f->tax()) }}</td></tr>
    <tr class="total"><td>Total</td><td></td><td class="r" style="font-size: 9.5pt">{{ \App\Support\Money::format($r->total_cents) }}</td></tr>
    @if ($showPayments ?? false)
        @foreach ($f->payments() as $p)
            <tr><td>Paid · {{ \App\Domain\Documents\DocumentFacts::card($p->card_brand, $p->card_last4) }}</td>
                <td class="ink2">{{ $p->paid_at ? \App\Support\LocalTime::format($p->paid_at, 'M j, Y · g:i A') : '' }}</td>
                <td class="r">−{{ \App\Support\Money::format($p->amount_cents) }}</td></tr>
        @endforeach
        @foreach ($r->refunds()->where('status', \App\Domain\Deposits\RefundStatus::Succeeded)->get() as $rf)
            <tr><td>Refunded</td><td class="ink2">{{ $rf->refunded_at ? \App\Support\LocalTime::format($rf->refunded_at, 'M j, Y') : '' }}</td><td class="r">+{{ \App\Support\Money::format($rf->amount_cents) }}</td></tr>
        @endforeach
        <tr class="total"><td>Balance due</td><td></td><td class="r">{{ \App\Support\Money::format($f->balance()) }}</td></tr>
    @endif
</table>
