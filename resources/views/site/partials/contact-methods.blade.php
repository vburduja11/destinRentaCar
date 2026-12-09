{{-- "Talk to us" rows (Figma 342:1294). Only the ways the business has set up in Settings › Business details. --}}
@props(['business'])
@php
    $phone = $business->phone();
    $methods = array_values(array_filter([
        $phone ? ['Call', $phone.' · anytime', 'tel:'.$business->phoneE164(), 'bg-ink text-gulf', 'phone'] : null,
        $phone ? ['Text message', $phone, 'sms:'.$business->phoneE164(), 'bg-gulf text-ink', 'message'] : null,
        $business->whatsappUrl() ? ['WhatsApp', 'Chat with us', $business->whatsappUrl(), 'bg-[#25d366] text-white', 'message'] : null,
        $business->facebookUrl() ? ['Facebook', 'Message us on Messenger', $business->facebookUrl(), 'bg-[#1877f2] text-white', 'facebook'] : null,
        $business->instagramUrl() ? ['Instagram', 'Send a DM', $business->instagramUrl(), '', 'instagram'] : null,
        $business->email() ? ['Email', $business->email(), 'mailto:'.$business->email(), 'bg-brand-soft text-gulf-deep', 'message'] : null,
    ]));
@endphp
<ul {{ $attributes->class('flex flex-col gap-1') }}>
    @foreach ($methods as $i => [$title, $detail, $href, $glyph, $icon])
        <li class="drc-launch-option" style="--i: {{ $i }}">
            <a href="{{ $href }}" @if (str_starts_with($href, 'http')) target="_blank" rel="noopener" @endif class="flex items-center gap-3 rounded-2xl p-2 transition-colors duration-quick ease-standard hover:bg-subtle">
                @if ($icon === 'instagram')
                    <x-site-instagram class="size-10 shrink-0" aria-hidden="true" />
                @else
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full {{ $glyph }}" aria-hidden="true">
                        @if ($icon === 'facebook')<span class="text-[22px] font-semibold leading-none">f</span>@else<x-dynamic-component :component="'site-'.$icon" class="size-5" />@endif
                    </span>
                @endif
                <span class="flex min-w-0 flex-1 flex-col font-medium">
                    <span class="text-label-m text-ink">{{ $title }}</span>
                    <span class="truncate text-caption text-ink-secondary">{{ $detail }}</span>
                </span>
                <x-site-chevron-right class="size-4 shrink-0 text-ink-secondary" aria-hidden="true" />
            </a>
        </li>
    @endforeach
</ul>
