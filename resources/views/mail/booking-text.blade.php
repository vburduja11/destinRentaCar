{{ $m->eyebrow }}

{{ $m->heading }}

{{ $m->intro }}

@foreach ($m->rows as [$label, $value])
{{ $label }}: {{ $value }}
@endforeach
@foreach ($m->sections as [$title, $rows])

{{ $title }}
@foreach ($rows as [$label, $value])
{{ $label }}: {{ $value }}
@endforeach
@endforeach
@foreach ($m->steps as $step)
{{ $loop->iteration }}. {{ $step }}
@endforeach
@if ($m->buttonLabel && $m->buttonUrl)

{{ $m->buttonLabel }}: {{ $m->buttonUrl }}
@endif
@if ($m->secondaryLabel && $m->secondaryUrl)
Enjoyed the trip? {{ $m->secondaryLabel }}: {{ $m->secondaryUrl }}

@endif
@if ($m->note)

{{ $m->note }}
@endif

--
@if ($staff)
Staff alert from the {{ $business->name() }} admin. Do not forward: contains customer details.
@else
{{ $business->name() }} · {{ $business->addressOneLine() }} · {{ $business->phone() }}
You get this email because you have a booking with us.
@endif
