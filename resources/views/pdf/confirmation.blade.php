{{-- Doc · Reservation confirmation (Figma 430:1129). --}}
@php($paid = $f->paid())
<x-pdf::layout :business="$business" :title="$kind->title()" :meta="'#'.$r->number.' · Issued '.\App\Support\LocalTime::format($issuedAt, 'M j, Y')">
    <x-pdf::parts.hero eyebrow="You're booked" :big="$r->vehicleClass->displayName()"
        :sub="\App\Support\LocalTime::format($r->pickup_at, 'D, M j, g:i A').' → '.\App\Support\LocalTime::format($r->return_at, 'D, M j, g:i A').' · '.$r->days.' '.str('day')->plural($r->days).' · '.$f->pickupPlace()"
        :pill="$f->balance() === 0 ? 'Paid in full' : 'Awaiting payment'" :tone="$f->balance() === 0 ? 'ok' : 'warn'" />

    <table class="box"><tr>
        <td class="cell" style="width: 33%">
            <div class="label">Pick up</div>
            <div class="lines">
                <div class="b">{{ \App\Support\LocalTime::format($r->pickup_at, 'D, M j · g:i A') }}</div>
                <div class="ink2">{{ $f->pickupPlace() }}</div>
            </div>
        </td>
        <td class="cell" style="width: 33%">
            <div class="label">Return</div>
            <div class="lines">
                <div class="b">{{ \App\Support\LocalTime::format($r->return_at, 'D, M j · g:i A') }}</div>
                <div class="ink2">{{ $f->returnPlace() === $f->pickupPlace() ? 'Same place' : $f->returnPlace() }}</div>
            </div>
        </td>
        <td class="cell">
            <div class="label">Drivers</div>
            <div class="lines">
                @forelse ($f->drivers() as $d)
                    <div @class(['b' => $loop->first, 'ink2' => ! $loop->first])>{{ $d->name }}{{ $loop->first ? '' : ' (additional)' }}</div>
                @empty
                    <div class="b">{{ $r->customer?->name }}</div>
                @endforelse
                <div class="ink2">Licenses: checked by staff</div>
            </div>
        </td>
    </tr></table>

    <div class="section">What you {{ $paid > 0 ? 'paid' : 'pay' }}</div>
    @include('pdf.parts.items', ['showPayments' => true])

    <div class="note">
        <div class="label">Deposit hold at pickup</div>
        <div class="ink2">We place a hold of {{ \App\Support\Money::format($f->depositAmount()) ?? 'the deposit set by our policy' }} on your card at pickup. It is not a charge. After return we release it, minus any charges under agreement term 4.</div>
    </div>

    <div class="section">Bring to the counter</div>
    <div class="lines ink2" style="margin-bottom: 10pt">
        <div>• Each driver's driver's license (the same one you uploaded)</div>
        <div>• Your insurance card</div>
        <div>• The card you paid with, for the deposit hold</div>
    </div>
    <div class="ink2 small">Change or cancel at destinrentacar.com/manage with booking #{{ $r->number }} and your last name. Changes are paid in full when saved.</div>
</x-pdf::layout>
