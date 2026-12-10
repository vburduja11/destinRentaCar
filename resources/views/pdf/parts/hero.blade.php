{{-- Tinted hero: eyebrow, big line, sub line and a status pill on the right. --}}
@props(['eyebrow', 'big', 'sub' => null, 'pill' => null, 'tone' => 'ok'])
<table class="hero"><tr>
    <td>
        <div class="eyebrow">{{ $eyebrow }}</div>
        <div class="big">{{ $big }}</div>
        @if ($sub)<div class="ink2">{{ $sub }}</div>@endif
    </td>
    @if ($pill)
        <td class="r" style="width: 120pt; vertical-align: middle"><span class="pill pill-{{ $tone }}">{{ $pill }}</span></td>
    @endif
</tr></table>
