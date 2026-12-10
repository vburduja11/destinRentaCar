{{--
    Vehicle inspection report (Figma 428:1013 p1 car, miles & damage; 428:1295 p2 checks, condition & sign).
    Pickup against return. Photos stay with the booking as WebP; this report lists them, it does not print them.
--}}
@php
    use App\Domain\Documents\DocumentFacts as F;
    use App\Domain\Inspections\InspectionChecklist as C;
    use App\Domain\Inspections\InspectionKind;
    use App\Support\LocalTime;
    use App\Support\Money;
    $pickup = $f->inspection(InspectionKind::Pickup);
    $return = $f->inspection(InspectionKind::Return);
    $v = $r->vehicle ?? $pickup?->vehicle;
    $body = C::diagramFor($v?->body_type);
    // Every mark on the car: pickup marks, plus new marks from the return (carried marks are the same damage).
    $damages = collect($pickup?->damages ?? [])->concat(collect($return?->damages ?? [])->whereNull('carried_from_id'))->sortBy('number')->values();
    $newIds = collect($return?->damages ?? [])->whereNull('carried_from_id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    $miles = $pickup?->odometer !== null && $return?->odometer !== null ? $return->odometer - $pickup->odometer : null;
    $fuelDown = $pickup?->fuel && $return?->fuel ? $pickup->fuel->quartersAbove($return->fuel) : null;
    $allowed = $f->allowedMiles();
    $hash = null;
@endphp
<x-pdf::layout :business="$business" :title="$kind->title()" :meta="'RA-'.$f->digits().' · '.($v?->label() ?? $r->vehicleClass->displayName())">
<style>
    .cmp th { width: auto; } .cmp td.k { font-weight: 600; }
    .diagram { border: 0.75pt solid #c7d6d3; padding: 8pt 10pt; margin-bottom: 10pt; }
    .ok { color: #1e6b34; } .bad { color: #b42318; }
    .sig { border: 0.75pt solid #c7d6d3; padding: 7pt 9pt; }
    .tight td { padding-top: 2pt; padding-bottom: 2pt; font-size: 7.5pt; line-height: 1.1; } .tight th { padding-top: 3pt; padding-bottom: 3pt; }
</style>

<div class="section">Pickup and return</div>
<table class="items cmp">
    <tr><th style="width: 22%"></th><th>At pickup</th><th>At return</th><th>Difference</th></tr>
    <tr><td class="k">Date and time</td><td>{{ $pickup?->completed_at ? LocalTime::format($pickup->completed_at, 'M j, Y · g:i A') : '—' }}</td><td>{{ $return?->completed_at ? LocalTime::format($return->completed_at, 'M j, Y · g:i A') : '—' }}</td><td class="ink2">—</td></tr>
    <tr><td class="k">Odometer (miles)</td><td>{{ $pickup?->odometer !== null ? number_format($pickup->odometer) : '—' }}</td><td>{{ $return?->odometer !== null ? number_format($return->odometer) : '—' }}</td>
        <td class="ink2">{{ $miles !== null ? number_format($miles).' driven'.($allowed !== null ? ' · '.number_format($allowed).' allowed' : '') : '—' }}</td></tr>
    <tr><td class="k">Fuel</td><td>{{ $pickup?->fuel?->label() ?? '—' }}</td><td>{{ $return?->fuel?->label() ?? '—' }}</td>
        <td class="ink2">{{ $fuelDown === null ? '—' : ($fuelDown > 0 ? [1 => '1/4', 2 => '1/2', 3 => '3/4', 4 => 'Full'][min(4, $fuelDown)].' tank down' : 'Same or more') }}</td></tr>
    <tr><td class="k">Place</td><td>{{ $f->pickupPlace() }}</td><td>{{ $return ? $f->returnPlace() : '—' }}</td><td class="ink2">—</td></tr>
    <tr><td class="k">Staff</td><td>{{ $pickup?->staff?->name ?? '—' }}</td><td>{{ $return?->staff?->name ?? '—' }}</td><td class="ink2">—</td></tr>
</table>

<div class="section">Damage · all four sides</div>
<div class="small ink2" style="margin-bottom: 6pt"><span class="sym">●</span> Found at pickup &nbsp; <span class="sym red">●</span> New at return &nbsp; Staff mark each side on the iPad; each mark needs a photo.</div>
<div class="diagram">
    <table>
        <tr>
            @foreach (['left' => 'Left · driver side', 'right' => 'Right · passenger side'] as $side => $label)
                <td style="width: 50%; padding: 0 6pt"><div class="label">{{ $label }}</div><img src="{{ F::diagramImage($body, $side, $damages, $newIds) }}" alt="" style="width: 190pt"></td>
            @endforeach
        </tr>
    </table>
    <table style="margin-top: 8pt">
        <tr>
            @foreach (['front' => 'Front', 'rear' => 'Rear'] as $side => $label)
                <td style="width: 30%; padding: 0 6pt"><div class="label">{{ $label }}</div><img src="{{ F::diagramImage($body, $side, $damages, $newIds) }}" alt="" style="width: 96pt"></td>
            @endforeach
            <td class="ink2" style="padding-left: 6pt"><div class="label" style="color: #0f1a1c">Notes</div>{{ $return?->check_note ?? $pickup?->check_note ?? 'No other notes.' }}</td>
        </tr>
    </table>
</div>

<div class="section">Damage list</div>
<table class="items">
    <tr><th style="width: 22pt">#</th><th>Where</th><th>Type</th><th>Found</th><th>Note</th><th class="r">Est. cost</th></tr>
    @forelse ($damages as $dm)
        @php($isNew = in_array($dm->id, $newIds, true))
        <tr><td>{{ $dm->number }}</td><td>{{ C::SIDES[$dm->side] ?? $dm->side }}{{ $dm->part ? ' · '.$dm->part : '' }}</td><td>{{ C::DAMAGE_KINDS[$dm->kind] ?? $dm->kind }}</td>
            <td @class(['red' => $isNew])>{{ $isNew ? 'Return' : 'Pickup' }}</td><td class="ink2">{{ $dm->note ?: '—' }}</td><td class="r">{{ $isNew && $dm->cost_cents ? Money::format($dm->cost_cents) : '—' }}</td></tr>
    @empty
        <tr><td colspan="6" class="ink2">No damage marked.</td></tr>
    @endforelse
</table>
<div class="ink2 small">Repair costs come from the shop estimate and are charged under agreement term 4. Damage marked at pickup is never charged.</div>

{{-- ── Page 2 ── --}}
<div class="page-break"></div>
@include('pdf.parts.head', ['title' => $kind->title(), 'meta' => 'RA-'.$f->digits().' · continued'])
<div class="section">Quick checks ({{ count(C::CHECKS) }})</div>
@php($halves = array_chunk(C::CHECKS, (int) ceil(count(C::CHECKS) / 2), true))
<table style="margin-bottom: 10pt"><tr>
    @foreach ($halves as $half)
        <td style="width: 50%; {{ $loop->first ? 'padding-right: 5pt' : 'padding-left: 5pt' }}">
            <table class="items tight" style="margin: 0">
                <tr><th>Check</th><th style="width: 36pt">Pickup</th><th style="width: 52pt">Return</th></tr>
                @foreach ($half as $key => $label)
                    @php($a = $pickup?->checks[$key] ?? null)
                    @php($b = $return?->checks[$key] ?? null)
                    <tr><td>{{ $label }}</td>
                        <td @class(['ok' => $a === 'ok', 'bad' => $a === 'issue'])>@if ($a === null)—@elseif ($a === 'ok')<span class="sym">✓</span>@else<span class="sym">✗</span> Issue @endif</td>
                        <td @class(['ok' => $b === 'ok', 'bad' => $b === 'issue'])>@if ($b === null)—@elseif ($b === 'ok')<span class="sym">✓</span>@else<span class="sym">✗</span> Issue @endif</td></tr>
                @endforeach
            </table>
        </td>
    @endforeach
</tr></table>

<div class="section">Condition ({{ count(C::AREAS) }} areas)</div>
@php($reconditioning = 0)
<table class="items tight">
    <tr><th>Area</th><th style="width: 54pt">Pickup</th><th style="width: 54pt">Return</th><th>Remarks</th><th class="r" style="width: 64pt">Est. cost</th></tr>
    @foreach (C::AREAS as $key => $label)
        @php($a = $pickup?->conditions[$key] ?? null)
        @php($b = $return?->conditions[$key] ?? null)
        @php($worse = $a && $b && C::ratingRank($b['rating'] ?? null) > C::ratingRank($a['rating'] ?? null))
        @php($reconditioning += (int) ($b['cost_cents'] ?? 0))
        <tr><td>{{ $label }}</td><td>{{ C::RATINGS[$a['rating'] ?? ''] ?? '—' }}</td><td @class(['bad' => $worse])>{{ C::RATINGS[$b['rating'] ?? ''] ?? '—' }}</td>
            <td class="ink2">{{ ($b['note'] ?? null) ?: (($a['note'] ?? null) ?: '—') }}</td><td class="r">{{ ($b['cost_cents'] ?? null) ? Money::format($b['cost_cents']) : '—' }}</td></tr>
    @endforeach
</table>


<div class="section">Signatures</div>
<div style="margin-bottom: 6pt">We hereby acknowledge the vehicle condition as outlined on this form.</div>
<table><tr>
    @foreach ([['Renter · at pickup', $pickup, $r->customer?->name], ['Renter · at return', $return, $r->customer?->name]] as [$label, $insp, $who])
        @php($sig = F::signatureImage($insp?->signaturePath()))
        <td style="width: 33%; padding-right: 6pt"><div class="sig">
            <div class="label">{{ $label }}</div>
            <div style="height: 26pt">@if ($sig)<img src="{{ $sig }}" alt="" style="height: 24pt">@elseif ($insp?->renter_absent)<span class="ink2 small">Renter not present (self-service)</span>@endif</div>
            @if ($insp?->renter_signed_via === 'agreement_online')<div class="ink2 small">Signed online with the rental agreement</div>@endif
            <div class="b">{{ $insp ? $who : '—' }}</div>
            <div class="ink2 small">{{ $insp?->completed_at ? LocalTime::format($insp->completed_at, 'M j · g:i A') : 'Not done yet' }}</div>
        </div></td>
    @endforeach
    <td><div class="sig">
        <div class="label">Authorized signature of {{ $business->name() }}</div>
        <div style="height: 26pt"></div>
        <div class="b">{{ collect([$pickup?->staff?->name, $return?->staff?->name])->filter()->unique()->implode(' · ') ?: '—' }}</div>
        <div class="ink2 small">{{ collect([$pickup?->completed_at, $return?->completed_at])->filter()->map(fn ($t) => LocalTime::format($t, 'M j'))->implode(' · ') ?: '—' }}</div>
    </div></td>
</tr></table>
<div class="ink2 small" style="margin-top: 8pt">Photos (four sides at pickup and at return, plus one per mark) are stored with the booking as WebP. This report lists them; they are not printed.</div>
</x-pdf::layout>
