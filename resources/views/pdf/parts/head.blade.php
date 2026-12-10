{{-- Doc / Header: logo, business, title and meta. Repeated at the top of each page of long documents. --}}
    <table class="doc-head"><tr>
        <td style="width: 92pt">
            <img src="{{ public_path('images/logo-mark.svg') }}" alt="" style="width: 26pt; height: 16pt; vertical-align: middle">
            <span style="display: inline-block; vertical-align: middle; margin-left: 4pt; line-height: 1">
                <span style="font-size: 11pt; font-weight: 600; letter-spacing: -0.3pt">Destin</span><br>
                <span style="font-size: 4.5pt; letter-spacing: 1.4pt; color: #007a66">RENT A CAR</span>
            </span>
        </td>
        <td style="font-size: 6.5pt; line-height: 1.5">
            <span class="b" style="font-size: 7.5pt">{{ $business->name() }}</span><br>
            <span class="ink2">{{ $business->addressOneLine() }}</span><br>
            <span class="ink2">{{ implode(' · ', array_filter([$business->phone(), $business->email()])) }}</span>
        </td>
        <td>
            <div class="title">{{ $title }}</div>
            <div class="meta">{{ $meta }}</div>
        </td>
    </tr></table>
    <div class="rule"></div>
