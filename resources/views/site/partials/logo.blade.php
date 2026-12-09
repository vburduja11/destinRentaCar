{{-- Logo (Figma 217:18408): car-swoosh mark + Geist wordmark. $dark for the footer. $size: lg (nav) or sm (mobile app bar). --}}
@props(['dark' => false, 'size' => 'lg'])
<a href="{{ route('home') }}" {{ $attributes->class(['inline-flex items-center rounded-xl', 'gap-3.5' => $size === 'lg', 'gap-2' => $size === 'sm']) }} aria-label="Destin Rent A Car, home">
    @if ($dark)
        <x-site-logo-mark-dark @class(['shrink-0', 'h-[38px] w-[61px]' => $size === 'lg', 'h-[24px] w-[38px]' => $size === 'sm']) aria-hidden="true" />
    @else
        <x-site-logo-mark @class(['shrink-0', 'h-[38px] w-[61px]' => $size === 'lg', 'h-[24px] w-[38px]' => $size === 'sm']) aria-hidden="true" />
    @endif
    <span class="flex flex-col font-semibold whitespace-nowrap" aria-hidden="true">
        <span @class(['tracking-[-0.035em]', 'text-[28px] leading-8' => $size === 'lg', 'text-[18px] leading-5' => $size === 'sm', 'text-white' => $dark, 'text-ink' => ! $dark])>Destin</span>
        <span @class(['tracking-[0.32em]', 'text-[11px] leading-[14px]' => $size === 'lg', 'text-[8px] leading-[10px]' => $size === 'sm', 'text-gulf' => $dark, 'text-gulf-deep' => ! $dark])>RENT A CAR</span>
    </span>
</a>
