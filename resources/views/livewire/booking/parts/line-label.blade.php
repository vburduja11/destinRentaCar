@php use App\Support\Money; @endphp
@switch($line->kind)
    @case('rental'){{ 'Rental · '.$line->quantity.' '.str('day')->plural($line->quantity).' × '.Money::format($line->unitCents) }}@break
    @case('addon'){{ $line->label.' × '.$line->quantity }}@break
    @default{{ $line->label }}
@endswitch
