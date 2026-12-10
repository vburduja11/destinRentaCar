{{ $business->name() }}

Your code for booking {{ $reservation->number }}: {{ $code }}

Type it on the My booking page. It works for {{ \App\Domain\Manage\ManageAccess::CODE_MINUTES }} minutes. Did not ask for this? You can ignore this email. Questions: {{ $business->phone() }}.
