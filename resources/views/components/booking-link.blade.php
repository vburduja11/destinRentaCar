{{-- A booking number that opens the booking workspace (Figma A05): every record links back to its booking. --}}
@props(['number'])
@if ($number)
    <a href="{{ \App\Filament\Pages\ReservationWorkspace::getUrl(['number' => $number]) }}" {{ $attributes->class('relative z-[1] font-medium text-ink underline decoration-border-strong underline-offset-4 hover:decoration-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold') }}>#{{ $number }}</a>
@endif
