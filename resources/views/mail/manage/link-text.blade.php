{{ $business->name() }}

Open booking {{ $reservation->number }}: {{ $url }}

The link works for {{ \App\Domain\Manage\ManageAccess::LINK_MINUTES }} minutes. Did not ask for this? You can ignore this email. Questions: {{ $business->phone() }}.
