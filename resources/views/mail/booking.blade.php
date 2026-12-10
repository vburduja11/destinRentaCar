{{-- Shared email (Figma emails 434:1375…): 600 px card, logo + status pill, eyebrow, heading, intro, details, button, note. Tables and inline styles only. --}}
@php
    $tones = [
        'ok' => ['#E6F4EA', '#1E6B34'], 'info' => ['#E7F0F8', '#1D5B8F'], 'warn' => ['#FFF3DC', '#8A4B00'],
        'danger' => ['#FDECEA', '#B42318'], 'brand' => ['#ECFAF6', '#007A66'],
    ];
    [$pillBg, $pillFg] = $tones[$m->tone] ?? $tones['ok'];
    $font = "font-family:Geist,-apple-system,'Segoe UI',Roboto,Arial,sans-serif";
@endphp
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light"><title>{{ $m->subject }}</title></head>
<body style="margin:0;padding:0;background:#EDF8F4;{{ $font }};color:#0F1A1C">
<div style="display:none;max-height:0;overflow:hidden">{{ $m->intro }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#EDF8F4">
<tr><td align="center" style="padding:40px 16px 24px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:552px;background:#FFFFFF;border:1px solid #DDE8E6;border-radius:16px">
        <tr><td style="padding:48px 32px 32px">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                {{-- Website logo (Figma 217:18408) as a PNG (mail clients don't show SVG), linked from the site so nothing is attached. --}}
                <td style="{{ $font }};line-height:1"><img src="{{ asset('images/email-logo.png') }}" width="143" height="40" alt="Destin Rent A Car" style="display:block;border:0;outline:none;text-decoration:none;width:143px;height:40px;font-size:15px;font-weight:600;color:#0F1A1C"></td>
                @if ($m->pill)
                    <td align="right"><span style="display:inline-block;background:{{ $pillBg }};color:{{ $pillFg }};border-radius:999px;padding:6px 12px;font-size:13px;font-weight:500">{{ $m->pill }}</span></td>
                @endif
            </tr></table>

            <p style="margin:40px 0 8px;font-size:12px;font-weight:600;letter-spacing:0.6px;text-transform:uppercase;color:#007A66">{{ $m->eyebrow }}</p>
            <h1 style="margin:0 0 8px;font-size:23px;line-height:30px;font-weight:600;letter-spacing:-0.3px;color:#0F1A1C">{{ $m->heading }}</h1>
            <p style="margin:0 0 20px;font-size:15px;line-height:22px;color:#44555A">{{ $m->intro }}</p>

            @if ($m->rows !== [])
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #DDE8E6;border-radius:10px;border-collapse:separate;margin:0 0 20px">
                    @foreach ($m->rows as [$label, $value])
                        <tr>
                            <td style="padding:12px 14px;font-size:14px;color:#44555A;width:36%;{{ $loop->last ? '' : 'border-bottom:1px solid #DDE8E6' }}">{{ $label }}</td>
                            <td style="padding:12px 14px;font-size:15px;font-weight:500;color:#0F1A1C;{{ $loop->last ? '' : 'border-bottom:1px solid #DDE8E6' }}">{{ $value }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif

            @foreach ($m->sections as [$title, $rows])
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #DDE8E6;border-radius:10px;border-collapse:separate;margin:0 0 16px">
                    <tr><td colspan="2" style="padding:10px 14px;background:#ECFAF6;border-radius:10px 10px 0 0;border-bottom:1px solid #DDE8E6;font-size:14px;font-weight:600;color:#0F1A1C">{{ $title }}</td></tr>
                    @foreach ($rows as [$label, $value])
                        <tr>
                            <td style="padding:12px 14px;font-size:14px;color:#44555A;width:36%;{{ $loop->last ? '' : 'border-bottom:1px solid #DDE8E6' }}">{{ $label }}</td>
                            <td style="padding:12px 14px;font-size:15px;font-weight:500;color:#0F1A1C;{{ $loop->last ? '' : 'border-bottom:1px solid #DDE8E6' }}">{{ $value }}</td>
                        </tr>
                    @endforeach
                </table>
            @endforeach

            @if ($m->steps !== [])
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 20px">
                    @foreach ($m->steps as $step)
                        <tr>
                            <td style="width:34px;padding:0 0 10px;vertical-align:top"><span style="display:inline-block;width:24px;height:24px;line-height:24px;border-radius:999px;background:#0F1A1C;color:#FFFFFF;text-align:center;font-size:12px;font-weight:600">{{ $loop->iteration }}</span></td>
                            <td style="padding:2px 0 10px;font-size:15px;line-height:22px;color:#0F1A1C">{{ $step }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif

            @if ($m->buttonLabel && $m->buttonUrl)
                <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 20px"><tr><td style="background:#0F1A1C;border-radius:999px">
                    <a href="{{ $m->buttonUrl }}" style="display:inline-block;padding:13px 24px;font-size:16px;font-weight:600;color:#FFFFFF;text-decoration:none">{{ $m->buttonLabel }}</a>
                </td></tr></table>
            @endif

            @if ($m->secondaryLabel && $m->secondaryUrl)
                <p style="margin:0 0 20px;font-size:15px;line-height:22px;color:#44555A">Enjoyed the trip? <a href="{{ $m->secondaryUrl }}" style="color:#0E6B5C;font-weight:600">{{ $m->secondaryLabel }}</a></p>
            @endif
            @if ($m->note)
                <p style="margin:0;font-size:14px;line-height:21px;color:#44555A">{{ $m->note }}</p>
            @endif
        </td></tr>
    </table>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:552px">
        <tr><td align="center" style="padding:16px 8px 0;font-size:12px;line-height:20px;color:#55666A">
            @if ($staff)
                Staff alert from the {{ $business->name() }} admin · sent to the bookings team<br>
                Open the admin to act. Do not forward: contains customer details.
            @else
                {{ $business->name() }} · {{ $business->addressOneLine() }}<br>
                {{ implode(' · ', array_filter([$business->phone(), $business->email(), 'destinrentacar.com'])) }}<br>
                You get this email because you have a booking with us.
            @endif
        </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
