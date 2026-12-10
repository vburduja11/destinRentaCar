{{ $business->name() }}

Pay for booking {{ $reservation->number }}: {{ \App\Support\Money::format($amountCents) }} in full confirms it.
{{ $url }}

The link works for {{ \App\Domain\Manage\PayLinks::HOURS }} hours. Questions: {{ $business->phone() }}.
