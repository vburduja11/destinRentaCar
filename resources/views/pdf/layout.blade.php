{{--
    Shared PDF frame (Figma "Documents & PDFs" 180:177): US Letter 612×792 pt, 36 pt margins,
    Doc / Header (logo, business, title, meta) and Doc / Footer (business, content hash, page x of y).
    dompdf: table layouts only, no grid or flex. Prints fine in black and white.
--}}
@props(['title', 'business', 'meta' => '', 'hash' => null])
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title }} · {{ $business->name() }}</title>
<style>
    @font-face { font-family: 'Geist'; font-weight: 400; src: url('{{ resource_path('fonts/geist/ttf/Geist-Regular.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Geist'; font-weight: 500; src: url('{{ resource_path('fonts/geist/ttf/Geist-Medium.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Geist'; font-weight: 600; src: url('{{ resource_path('fonts/geist/ttf/Geist-SemiBold.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Geist'; font-weight: 700; src: url('{{ resource_path('fonts/geist/ttf/Geist-Bold.ttf') }}') format('truetype'); }
    @page { margin: 36pt 36pt 58pt 36pt; }
    * { box-sizing: border-box; }
    body { font-family: 'Geist', sans-serif; font-size: 8pt; line-height: 1.25; color: #0f1a1c; margin: 0; }
    table { border-collapse: collapse; width: 100%; }
    td, th { vertical-align: top; padding: 0; }
    .muted { color: #55666a; } .ink2 { color: #44555a; } .brand { color: #007a66; } .red { color: #b42318; }
    .b { font-weight: 600; } .m { font-weight: 500; } .r { text-align: right; } .c { text-align: center; }
    .doc-head td { vertical-align: middle; }
    .doc-head .title { font-size: 15pt; font-weight: 600; letter-spacing: -0.2pt; text-align: right; }
    .doc-head .meta { font-size: 7pt; color: #44555a; text-align: right; }
    .rule { border-top: 2.5pt solid #0f1a1c; margin: 10pt 0 14pt; }
    .footer { position: fixed; bottom: -36pt; left: 0; right: 0; border-top: 0.75pt solid #dde8e6; padding-top: 6pt; font-size: 6.5pt; color: #55666a; }
    .hero { background: #ecfaf6; padding: 12pt 14pt 11pt; margin-bottom: 12pt; }
    .eyebrow { font-size: 6pt; font-weight: 600; letter-spacing: 0.6pt; text-transform: uppercase; color: #007a66; }
    .hero .big { font-size: 17pt; font-weight: 600; letter-spacing: -0.3pt; margin: 3pt 0; }
    .pill { display: inline-block; padding: 4pt 10pt; border-radius: 10pt; font-size: 8pt; font-weight: 500; }
    .pill-ok { background: #e6f4ea; color: #1e6b34; } .pill-info { background: #e7f0f8; color: #1d5b8f; } .pill-warn { background: #fff3dc; color: #8a4b00; }
    .box { border: 0.75pt solid #c7d6d3; margin-bottom: 12pt; }
    .box td.cell { padding: 8pt 10pt; border-right: 0.75pt solid #c7d6d3; }
    .box td.cell:last-child { border-right: 0; }
    .label { font-size: 6pt; font-weight: 600; letter-spacing: 0.6pt; text-transform: uppercase; margin-bottom: 4pt; }
    .lines { margin-bottom: 4pt; }
    .lines div { margin-bottom: 2pt; }
    .items { border: 0.75pt solid #c7d6d3; margin-bottom: 12pt; }
    .items th { background: #ecfaf6; font-size: 6pt; font-weight: 600; letter-spacing: 0.6pt; text-transform: uppercase; text-align: left; padding: 4pt 10pt; line-height: 1.15; border-bottom: 0.75pt solid #c7d6d3; }
    .items td { padding: 3.5pt 10pt; line-height: 1.2; border-bottom: 0.75pt solid #dde8e6; }
    .items tr.total td { background: #ecfaf6; font-weight: 600; }
    .items tr:last-child td { border-bottom: 0; }
    .section { font-size: 6.5pt; font-weight: 600; letter-spacing: 0.6pt; text-transform: uppercase; border-left: 2.5pt solid #0f1a1c; padding-left: 6pt; margin: 4pt 0 8pt; }
    .note { border: 0.75pt solid #c7d6d3; padding: 9pt 10pt; margin-bottom: 12pt; }
    .note .label { margin-bottom: 4pt; }
    .stamp { position: absolute; border: 2.5pt solid #2f7a45; color: #2f7a45; padding: 4pt 14pt; transform: rotate(-12deg); text-align: center; opacity: 0.85; }
    .stamp .word { font-size: 26pt; font-weight: 700; letter-spacing: 3pt; }
    .stamp .sub { font-size: 6.5pt; letter-spacing: 1.2pt; text-transform: uppercase; }
    .small { font-size: 6.5pt; }
    .page-break { page-break-before: always; }
    .sym { font-family: 'DejaVu Sans', sans-serif; }
</style>
</head>
<body>
    <div class="footer">
        <table><tr>
            <td>{{ $business->name() }} · Legal name: {{ $business->legalName() ?? 'to be confirmed' }} · destinrentacar.com</td>
            <td class="r" style="padding-right: 52pt">@if ($hash)<span>Content hash {{ \App\Domain\Documents\DocumentFacts::shortHash($hash) }}</span>@endif</td>
        </tr></table>
    </div>

    @include('pdf.parts.head', ['title' => $title, 'meta' => $meta])

    {{ $slot }}
</body>
</html>
