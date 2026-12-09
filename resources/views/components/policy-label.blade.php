{{--
    Violet label for anything the owner has not approved yet.
    Hidden unless config('drc.approval_labels') is on (owner asked to take these texts off, Dec 9).
    <x-policy-label variant="price_tbc" />  or  <x-policy-label :status="$setting->status" />
--}}
@props(['variant' => null, 'status' => null])

@php
    $variant ??= match ($status) {
        \App\Domain\Settings\SettingStatus::NeedsClientApproval => 'needs_approval',
        \App\Domain\Settings\SettingStatus::NotConfigured => 'not_configured',
        default => null,
    };
    $text = match ($variant) {
        'needs_approval' => 'Needs client approval',
        'not_configured' => 'Not configured',
        'price_tbc' => 'Price to be confirmed',
        'policy_pending' => 'Policy pending',
        default => null,
    };
@endphp

@if ($text && config('drc.approval_labels'))
    <span {{ $attributes->class('inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border border-dashed border-policy-solid/60 bg-policy-bg px-2.5 py-1 text-label-s font-medium text-policy') }}>
        <svg aria-hidden="true" class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>
        {{ $text }}
    </span>
@endif
