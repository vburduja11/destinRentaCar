{{--
    Rental agreement (Figma 418:890 p1 details & charges, 419:913 p2 terms, 419:1047 p3 sign-off).
    Every field of the client's paper form. DOB, license and policy numbers shown in full here only (owner, Dec 10); masked everywhere else. Florida notice on p1 and p3.
--}}
@php
    use App\Domain\Agreements\AgreementSigning;
    use App\Domain\Agreements\AgreementTerms;
    use App\Domain\Documents\DocumentFacts as F;
    use App\Domain\Inspections\InspectionKind;
    use App\Support\LocalTime;
    use App\Support\Money;
    $agreement = $source instanceof \App\Models\Agreement ? $source : $f->agreement();
    $drivers = $f->drivers();
    $main = $drivers->first();
    $extra = $drivers->slice(1)->values();
    $v = $r->vehicle;
    $out = $f->inspection(InspectionKind::Pickup);
    $in = $f->inspection(InspectionKind::Return);
    $allowed = $f->allowedMiles();
    $maxDays = $f->policyValue('trip.max_days');
    $minAge = $f->policyValue('drivers.min_age');
    $deposit = $f->depositAmount();
    $hash = $agreement?->content_hash;
    $meta = ($agreement?->number ?? $number).' · Booking #'.$r->number;
    $d = fn ($date) => $date ? LocalTime::format($date, 'm/d/Y') : '—';
    $paid = $f->payments();
@endphp
<x-pdf::layout :business="$business" :title="$kind->title()" :meta="$meta.' · '.LocalTime::format($r->pickup_at, 'M j, Y')" :hash="$hash">
<style>
    .grid { border: 0.75pt solid #c7d6d3; margin-bottom: 9pt; }
    .grid td { border: 0.75pt solid #c7d6d3; padding: 2.5pt 6pt; line-height: 1.15; }
    .grid .k { font-size: 6.2pt; font-weight: 600; letter-spacing: 0.5pt; text-transform: uppercase; color: #44555a; display: block; margin-bottom: 1pt; }
    .charges td { padding: 3.5pt 7pt; border-bottom: 0.75pt solid #dde8e6; }
    /* dompdf draws line-height about 1.4× the value given: 5.4pt here prints near 7.6pt, so the terms fit page 2. */
    .terms { font-size: 6.4pt; line-height: 5.4pt; color: #0f1a1c; }
    .terms h2, .terms h3 { font-size: 6.8pt; line-height: 8.4pt; font-weight: 600; margin: 5pt 0 1.5pt; text-transform: uppercase; }
    .terms h2:first-child, .terms h3:first-child { margin-top: 0; }
    .terms p { margin: 0 0 2.5pt; } .terms ul, .terms ol { margin: 0 0 2.5pt 10pt; padding: 0; } .terms li { margin: 0; }
    .terms blockquote { margin: 2.5pt 0; padding: 2.5pt 5pt; border-left: 2pt solid #007a66; background: #ecfaf6; }
    .cols td { vertical-align: top; }
    .sigbox { border: 0.75pt solid #c7d6d3; padding: 8pt 10pt; }
    .sigpad { background: #ecfaf6; height: 44pt; padding: 3pt 8pt; }
    .notice { background: #ecfaf6; padding: 10pt 12pt; margin-bottom: 10pt; }
    .lea { border: 1.5pt solid #0f1a1c; margin-bottom: 10pt; }
    .lea .bar { background: #0f1a1c; color: #ffffff; text-align: center; font-size: 11pt; font-weight: 600; letter-spacing: 1.2pt; padding: 6pt; }
</style>

{{-- ── Page 1 · details & charges ── --}}
<table><tr>
<td style="width: 62%; padding-right: 10pt">
    <div class="section">Renter</div>
    <table class="grid">
        <tr><td colspan="3"><span class="k">Renter name</span>{{ $main?->name ?? $r->customer?->name }}</td><td><span class="k">Date of birth</span>{{ $main?->dob ? \Carbon\CarbonImmutable::parse($main->dob)->format('M j, Y') : '—' }}</td></tr>
        <tr><td colspan="2"><span class="k">Home address (as on driver's license)</span>{{ $main?->address ?: '—' }}</td><td><span class="k">City</span>{{ $main?->address_city ?: '—' }}</td><td><span class="k">State / ZIP</span>{{ trim(($main?->address_state ? \App\Domain\Drivers\MainDriverIntake::stateCode($main->address_state) : '').' '.($main?->address_zip ?? '')) ?: '—' }}</td></tr>
        <tr><td colspan="2"><span class="k">Mobile phone</span>{{ $main?->phone ? $main->phoneDisplay() : $r->customer?->phoneDisplay() }}</td><td colspan="2"><span class="k">Email</span>{{ $main?->email ?? $r->customer?->email }}</td></tr>
        <tr><td><span class="k">Driver's license no.</span>{{ $main?->license_number ?: '—' }}</td><td><span class="k">State</span>{{ $main?->license_state ?? '—' }}</td><td><span class="k">Issued</span>{{ $d($main?->license_issued) }}</td><td><span class="k">Expires</span>{{ $d($main?->license_expires) }}</td></tr>
        <tr><td colspan="2"><span class="k">Insurance company</span>{{ $main?->insurer ?: '—' }}</td><td colspan="2"><span class="k">Policy no.</span>{{ $main?->policy_number ?: '—' }}</td></tr>
    </table>

    <div class="section">Additional drivers</div>
    <table class="grid">
        @forelse ($extra as $x)
            <tr><td><span class="k">Name</span>{{ $x->name }}</td><td><span class="k">Date of birth</span>{{ $x->dob ? \Carbon\CarbonImmutable::parse($x->dob)->format('M j, Y') : '—' }}</td><td><span class="k">License / state</span>{{ $x->license_number }} · {{ $x->license_state }}</td><td><span class="k">Expires</span>{{ $d($x->license_expires) }}</td></tr>
        @empty
            <tr><td><span class="k">Name</span>None</td><td><span class="k">Date of birth</span>—</td><td><span class="k">License / state</span>—</td><td><span class="k">Expires</span>—</td></tr>
        @endforelse
    </table>

    <div class="section">Vehicle</div>
    <table class="grid">
        <tr><td colspan="3"><span class="k">Vehicle</span>{{ $v?->vehicleClass->name ?? $r->vehicleClass->displayName() }}</td><td><span class="k">Color</span>{{ $v?->color ?? '—' }}</td></tr>
        <tr><td colspan="2"><span class="k">Year / make / model</span>{{ $v ? (trim($v->year.' '.($v->make ?? $v->vehicleClass->make).' '.($v->model ?? trim(\Illuminate\Support\Str::after($v->vehicleClass->name, (string) $v->vehicleClass->make))))) : '—' }}</td><td colspan="2"><span class="k">Plate</span>{{ $v?->plate ? $v->plateLine() : '—' }}</td></tr>
        <tr><td colspan="4"><span class="k">VIN</span>{{ $v?->vin ?? '—' }}</td></tr>
    </table>

    <div class="section">Trip</div>
    <table class="grid">
        <tr><td colspan="2"><span class="k">Out · date &amp; time</span>{{ LocalTime::format($out?->completed_at ?? $r->pickup_at, 'M j, Y · g:i A') }}</td><td colspan="3"><span class="k">Due · date &amp; time</span>{{ LocalTime::format($r->return_at, 'M j, Y · g:i A') }}</td></tr>
        <tr><td colspan="2"><span class="k">Pickup place</span>{{ $f->pickupPlace() }}</td><td colspan="3"><span class="k">Return place</span>{{ $f->returnPlace() }}</td></tr>
        <tr><td colspan="2"><span class="k">In · date &amp; time</span>{{ $in?->completed_at ? LocalTime::format($in->completed_at, 'M j, Y · g:i A') : '—' }}</td><td colspan="3"><span class="k">Max rental</span>{{ is_int($maxDays) ? $maxDays.' days' : '—' }}</td></tr>
        <tr>
            <td><span class="k">Miles out</span>{{ $out?->odometer !== null ? number_format($out->odometer) : '—' }}</td>
            <td><span class="k">Miles in</span>{{ $in?->odometer !== null ? number_format($in->odometer) : '—' }}</td>
            <td><span class="k">Allowed</span>{{ $allowed !== null ? number_format($allowed).' mi' : '—' }}</td>
            <td><span class="k">Fuel out</span>{{ $out?->fuel?->label() ?? '—' }}</td>
            <td><span class="k">Fuel in</span>{{ $in?->fuel?->label() ?? '—' }}</td>
        </tr>
    </table>
</td>
<td>
    <div class="section">Charges</div>
    <table class="grid charges">
        @foreach ($f->lines() as $line)
            <tr><td>{{ $loop->first && $line['detail'] !== '' ? $line['detail'] : $line['label'] }}</td><td class="r">{{ Money::format($line['amount']) }}</td></tr>
        @endforeach
        <tr><td>Delivery / collection</td><td class="r">{{ Money::format(collect($f->lines())->filter(fn ($l) => str_contains(strtolower($l['label']), 'deliver') || str_contains(strtolower($l['label']), 'collect'))->sum('amount')) }}</td></tr>
        <tr><td class="b">Subtotal</td><td class="r b">{{ Money::format($f->subtotal()) }}</td></tr>
        <tr><td>Sales tax</td><td class="r">{{ Money::format($f->tax()) }}</td></tr>
        <tr style="background: #ecfaf6"><td class="b">Total</td><td class="r b">{{ Money::format($r->total_cents) }}</td></tr>
        @foreach ($paid as $p)
            <tr><td>Paid · {{ F::card($p->card_brand, $p->card_last4) }}{{ $p->paid_at ? ' · '.LocalTime::format($p->paid_at, 'M j') : '' }}</td><td class="r">{{ Money::format($p->amount_cents) }}</td></tr>
        @endforeach
        <tr><td class="b">Balance</td><td class="r b">{{ Money::format($f->balance()) }}</td></tr>
        <tr><td>Deposit hold (separate)</td><td class="r">{{ $deposit !== null ? Money::format($deposit) : '—' }}</td></tr>
    </table>
    <div class="ink2 small" style="margin-bottom: 9pt">Rates do not include fuel. Paid in full at booking. The deposit hold is placed on your card at pickup and released after the return inspection.</div>
</td>
</tr></table>

<div class="notice">
    <div class="label brand">Florida notice (§ 627.7263)</div>
    <div class="b" style="font-size: 9pt; line-height: 1.35">{{ AgreementTerms::FLORIDA_NOTICE }}</div>
</div>
<div class="ink2 small">@if (is_int($minAge))No driver under {{ $minAge }}. @endif Only the drivers named above may drive. Terms on page 2. Signatures on page 3.</div>

{{-- ── Page 2 · terms, two columns (owner, Dec 10) ── --}}
<div class="page-break"></div>
@include('pdf.parts.head', ['title' => $kind->title().' · Terms', 'meta' => ($agreement?->number ?? $number).' · You = renter and listed drivers · We = '.$business->name()])
@php([$termsLeft, $termsRight] = \App\Domain\Documents\TermsColumns::split($agreement?->terms_html ?? ''))
<table class="cols"><tr>
    <td style="width: 50%; padding-right: 8pt"><div class="terms">{!! $termsLeft !!}</div></td>
    <td style="width: 50%; padding-left: 8pt; border-left: 0.75pt solid #dde8e6"><div class="terms">{!! $termsRight !!}</div></td>
</tr></table>
<div class="note" style="margin-top: 6pt; background: #ecfaf6; border: 0">
    <div class="label">Warning</div>
    <div class="small">• Read all terms carefully. • Report all accidents right away. • You are responsible for all traffic and parking violations and tolls. • Only the drivers named on page 1 may drive.</div>
</div>

{{-- ── Page 3 · sign-off ── --}}
<div class="page-break"></div>
@include('pdf.parts.head', ['title' => $kind->title().' · Sign-off', 'meta' => $meta])
<table class="items">
    <tr><th>Renter acknowledgements</th><th class="r" style="width: 70pt">Initials</th></tr>
    @foreach (AgreementSigning::KEY_TERMS as $key => [$label])
        <tr><td>{{ AgreementSigning::termLabel($key) }}</td><td class="r"><span class="pill pill-ok" style="font-weight: 600">{{ $agreement?->initials[$key] ?? '—' }}</span></td></tr>
    @endforeach
</table>

@php($renterSig = F::signatureImage($agreement?->signaturePath('renter')))
@php($clerkSig = F::signatureImage($agreement?->signaturePath('clerk')))
<table style="margin-bottom: 10pt"><tr>
    <td style="width: 50%; padding-right: 6pt"><div class="sigbox">
        <div class="label">Renter signature</div>
        <div class="sigpad">@if ($renterSig)<img src="{{ $renterSig }}" alt="" style="height: 40pt">@endif</div>
        <div class="b" style="margin-top: 5pt">{{ $main?->name ?? $r->customer?->name }}</div>
        <div class="ink2 small">{{ $agreement?->renter_signed_at ? 'Signed '.LocalTime::format($agreement->renter_signed_at, 'M j, Y · g:i A').' · '.($agreement->signed_via === 'online' ? 'online' : 'counter iPad') : 'Not signed yet' }}</div>
    </div></td>
    <td style="padding-left: 6pt"><div class="sigbox">
        <div class="label">Authorized rental clerk signature</div>
        <div class="sigpad">@if ($clerkSig)<img src="{{ $clerkSig }}" alt="" style="height: 40pt">@endif</div>
        <div class="b" style="margin-top: 5pt">{{ $agreement?->clerk?->name ?? '—' }}</div>
        <div class="ink2 small">{{ $agreement?->clerk_signed_at ? 'Signed '.LocalTime::format($agreement->clerk_signed_at, 'M j, Y · g:i A') : 'Not signed yet' }}</div>
    </div></td>
</tr></table>

<table class="box"><tr>
    <td class="cell" style="width: 33%"><div class="label">Checked out by</div><div class="b">{{ $out?->staff?->name ?? '—' }}</div><div class="ink2 small">{{ $out?->completed_at ? LocalTime::format($out->completed_at, 'M j · g:i A') : 'At pickup' }}</div></td>
    <td class="cell" style="width: 33%"><div class="label">Checked in by</div><div class="b">{{ $in?->staff?->name ?? '—' }}</div><div class="ink2 small">{{ $in?->completed_at ? LocalTime::format($in->completed_at, 'M j · g:i A') : 'At return' }}</div></td>
    <td class="cell"><div class="label">Extended to</div><div class="b">—</div><div class="ink2 small">Date · initials</div></td>
</tr></table>

<div class="notice">
    <div class="label brand">Florida notice · § 627.7263</div>
    <div class="b" style="font-size: 9pt; line-height: 1.35">{{ AgreementTerms::FLORIDA_NOTICE }}</div>
</div>

<div class="lea">
    <div class="bar">ATTENTION LAW ENFORCEMENT</div>
    <div class="c b" style="padding: 9pt 14pt; font-size: 8pt; line-height: 1.4">
        IF THIS AUTO IS STOPPED FOR ANY REASON AND THE DRIVER IS NOT AUTHORIZED ON THIS RENTAL AGREEMENT, CONSIDER THIS AUTO STOLEN. PLEASE IMPOUND AUTO, TAKE NECESSARY ACTION AGAINST THE DRIVER AND CALL OUR RENTAL OFFICE.
        <div class="brand" style="margin-top: 6pt">Rental office · {{ $business->phone() }}</div>
    </div>
</div>
<div class="ink2 small">Signed electronically. The content hash in the footer identifies this exact signed version; any change creates a new version.</div>
</x-pdf::layout>
