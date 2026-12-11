{{-- Bill to / Booking box shared by receipts and invoices. --}}
<table class="box"><tr>
    <td class="cell" style="width: 50%">
        <div class="label">Bill to</div>
        <div class="lines">
            <div class="b">{{ $r->customer?->name }}</div>
            <div class="ink2">{{ $r->customer?->email }}</div>
            <div class="ink2">{{ $r->customer?->phoneDisplay() }}</div>
            <div class="ink2">Home address as on driver's license on file</div>
        </div>
    </td>
    <td class="cell">
        <div class="label">Booking</div>
        <div class="lines">
            <div class="b">#{{ $r->number }}</div>
            <div class="ink2">{{ $f->car() }}</div>
            <div class="ink2">{{ $f->dates() }}</div>
            <div class="ink2">{{ $f->pickupPlace() }}</div>
        </div>
    </td>
</tr></table>
