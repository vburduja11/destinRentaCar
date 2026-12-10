{{-- Doc · Additional charges invoice (Figma 430:1471): refuel, miles, cleaning, damage, late return, tax. --}}
@php
    use App\Support\LocalTime;
    use App\Support\Money;
    $lines = $f->returnLines();
    $subtotal = (int) $lines->sum('amount_cents');
    $tax = $f->returnTax();
    $total = $subtotal + $tax;
    $deposit = $r->deposits()->where('kept_cents', '>', 0)->latest('attempt')->first();
    $fromHold = min($total, (int) ($deposit?->kept_cents ?? 0));
    $paidAfter = (int) $r->payments()->where('status', \App\Domain\Payments\PaymentStatus::Succeeded)->where('purpose', 'extra_charge')->sum('amount_cents');
    $due = max(0, $total - $fromHold - $paidAfter);
    $returnedAt = $r->inspections()->where('kind', \App\Domain\Inspections\InspectionKind::Return)->value('completed_at');
@endphp
<x-pdf::layout :business="$business" :title="$kind->title()" :meta="$number.' · #'.$r->number.' · '.LocalTime::format($issuedAt, 'M j, Y')">
    <x-pdf::parts.hero eyebrow="After return" :big="Money::format($total)"
        :sub="'From the return inspection'.($returnedAt ? ' on '.LocalTime::format(\Illuminate\Support\Carbon::parse($returnedAt), 'M j') : '').'. Each line links to its proof.'"
        :pill="$total === 0 ? 'No charges' : ($due === 0 ? 'Charged' : 'Balance due')" :tone="$total === 0 ? 'ok' : 'warn'" />
    @include('pdf.parts.parties')
    <div style="position: relative">
        <table class="items">
            <tr><th>Item</th><th style="width: 34%">Detail</th><th class="r" style="width: 18%">Amount</th></tr>
            @forelse ($lines as $line)
                <tr><td>{{ $line->label }}</td><td class="ink2">{{ $line->inspection_id ? 'Return inspection' : 'Added by staff' }}</td><td class="r">{{ Money::format($line->amount_cents) }}</td></tr>
            @empty
                <tr><td colspan="3" class="ink2">No additional charges.</td></tr>
            @endforelse
            <tr><td>Subtotal</td><td></td><td class="r">{{ Money::format($subtotal) }}</td></tr>
            <tr><td>{{ $f->returnTaxLabel() }}</td><td class="ink2">On taxable items</td><td class="r">{{ Money::format($tax) }}</td></tr>
            <tr class="total"><td>Total</td><td></td><td class="r" style="font-size: 9.5pt">{{ Money::format($total) }}</td></tr>
            @if ($fromHold > 0)
                <tr><td>Taken from deposit hold</td><td class="ink2">{{ \App\Domain\Documents\DocumentFacts::card($deposit?->card_brand, $deposit?->card_last4) }}{{ $deposit?->settled_at ? ' · '.LocalTime::format($deposit->settled_at, 'M j') : '' }}</td><td class="r">−{{ Money::format($fromHold) }}</td></tr>
            @endif
            @if ($paidAfter > 0)
                <tr><td>Paid</td><td class="ink2">Card on file</td><td class="r">−{{ Money::format($paidAfter) }}</td></tr>
            @endif
            <tr class="total"><td>Balance due</td><td></td><td class="r">{{ Money::format($due) }}</td></tr>
        </table>
        @if ($due === 0 && $total > 0)
            <div class="stamp" style="left: 250pt; top: {{ 40 + 18 * $lines->count() }}pt">
                <div class="word">PAID</div>
                <div class="sub">{{ $deposit?->settled_at ? LocalTime::format($deposit->settled_at, 'M j, Y') : '' }}{{ $fromHold > 0 ? ' · Deposit hold' : '' }}</div>
            </div>
        @endif
    </div>
    <div class="note">
        <div class="label">Questions or disputes</div>
        <div class="lines ink2">
            <div>Reply to the email or call {{ $business->phone() }} within 14 days. We send the inspection photos with every damage line.</div>
            <div>If the hold does not cover the total, we charge the card saved at booking, or send you a pay link if that fails.</div>
            <div>Damage marked at pickup is never charged.</div>
        </div>
    </div>
</x-pdf::layout>
