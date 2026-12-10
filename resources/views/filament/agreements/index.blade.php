{{-- Figma A08b Agreements — list & detail (391:3230). --}}
@php
    use App\Support\LocalTime;
    $rows = $this->list();
    $agreement = $this->current();
@endphp
<x-filament-panels::page>
    @if ($rows->isEmpty())
        <div class="drc-card flex flex-col items-center gap-2 p-12 text-center">
            <span class="flex size-14 items-center justify-center rounded-full bg-brand-soft text-gulf-deep"><x-filament::icon icon="drc-agreements" class="size-7" /></span>
            <p class="text-h4 font-semibold text-ink">No agreements yet</p>
            <p class="text-label-m text-ink-secondary">Each paid booking gets its agreement here, ready to sign online or at the counter.</p>
        </div>
    @else
        <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_460px]">
            <section class="drc-card overflow-hidden" aria-label="Agreements">
                <table class="w-full text-left">
                    <thead class="bg-subtle">
                        <tr class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-ink-secondary">
                            <th scope="col" class="px-5 py-3.5">Agreement</th>
                            <th scope="col" class="px-5 py-3.5">Customer</th>
                            <th scope="col" class="px-5 py-3.5">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="agreement-{{ $row->id }}" wire:click="select({{ $row->id }})" @class(['cursor-pointer border-t border-border transition-colors hover:bg-subtle', 'bg-brand-soft/60' => $row->id === $agreement?->id])>
                                <td class="px-5 py-4">
                                    <button type="button" wire:click.stop="select({{ $row->id }})" class="text-admin-body font-medium text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold" @if ($row->id === $agreement?->id) aria-current="true" @endif>{{ $row->label() }}</button>
                                </td>
                                <td class="px-5 py-4 text-admin-body text-ink">{{ $row->reservation->customer?->name }}</td>
                                <td class="px-5 py-4"><x-status-badge :tone="$row->status->tone()" :label="$row->status->label()" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            @if ($agreement)
                @php $r = $agreement->reservation; @endphp
                <section class="drc-card flex flex-col gap-5 p-6" aria-labelledby="agreement-title" wire:key="detail-{{ $agreement->id }}">
                    <div class="flex items-start justify-between gap-3">
                        <h2 id="agreement-title" class="text-h3 font-semibold text-ink">{{ $agreement->number }} · version {{ $agreement->version }}</h2>
                        <x-status-badge :tone="$agreement->status->tone()" :label="$agreement->status->label()" />
                    </div>
                    <dl class="flex flex-col text-admin-body">
                        @foreach (array_filter([
                            'Booking' => '#'.$r->number,
                            'Renter' => $r->customer?->name,
                            'Car' => $r->vehicleClass?->displayName(),
                            'Signed' => $agreement->renter_signed_at ? LocalTime::format($agreement->renter_signed_at, 'M j, g:i A').' · '.($agreement->signed_via === 'counter' ? 'counter iPad' : 'online') : 'Not yet',
                            'Clerk' => $agreement->clerk?->name,
                            'Terms' => $agreement->template->statusLine(),
                            'Voided' => $agreement->voided_at ? LocalTime::format($agreement->voided_at, 'M j, g:i A').' · '.$agreement->voider?->name.' · '.$agreement->void_reason : null,
                        ]) as $label => $value)
                            <div class="grid grid-cols-[132px_minmax(0,1fr)] gap-3 border-border py-3 [&:not(:last-child)]:border-b">
                                <dt class="text-ink-secondary">{{ $label }}</dt>
                                <dd class="font-medium text-ink">@if ($label === 'Booking')<x-booking-link :number="$r->number" />@else{{ $value }}@endif</dd>
                            </div>
                        @endforeach
                    </dl>

                    @if ($agreement->isSigned())
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach (array_filter(['Renter' => $agreement->signaturePath('renter'), 'Clerk' => $agreement->signaturePath('clerk')]) as $who => $path)
                                <figure class="flex flex-col gap-1">
                                    <svg viewBox="0 0 600 200" class="w-full rounded-xl bg-subtle" role="img" aria-label="{{ $who }} signature"><path d="{{ $path }}" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" class="text-ink" /></svg>
                                    <figcaption class="text-caption text-ink-secondary">{{ $who }}</figcaption>
                                </figure>
                            @endforeach
                        </div>
                        @if ($agreement->initials)
                            <p class="text-label-s text-ink-secondary">Initialed: {{ collect(\App\Domain\Agreements\AgreementSigning::KEY_TERMS)->map(fn ($t, $k) => $t[0].' ('.($agreement->initials[$k] ?? '—').')')->implode(' · ') }}</p>
                        @endif
                    @endif

                    @if ($agreement->status !== \App\Domain\Agreements\AgreementStatus::Voided)
                        <p class="flex items-start gap-2.5 rounded-[14px] bg-info-bg px-4 py-3 text-label-s text-info">
                            <x-filament::icon icon="drc-lock" class="mt-0.5 size-4 shrink-0" />
                            {{ $agreement->isSigned() ? 'Signed agreements cannot be edited. Void & reissue creates version '.($agreement->version + 1).' and keeps this one on file.' : 'Waiting for the renter. They can sign online from their booking, or here on the counter iPad.' }}
                        </p>
                        <div class="flex flex-wrap items-center gap-3">
                            @unless ($agreement->isSigned())
                                <x-filament::button tag="a" :href="\App\Filament\Pages\SignAtCounter::getUrl(['agreement' => $agreement->id])" size="lg" icon="drc-arrow-right" icon-position="after">Sign at counter</x-filament::button>
                            @endunless
                            @if ($this->canVoid())
                                <x-filament::button color="danger" size="lg" x-on:click="$dispatch('open-modal', { id: 'void-agreement' })">Void &amp; reissue</x-filament::button>
                            @endif
                            <span class="text-caption text-ink-secondary">Void &amp; reissue: Manager or Owner only</span>
                        </div>
                    @endif
                </section>
            @endif
        </div>
    @endif

    <x-filament::modal id="void-agreement" width="lg">
        <x-slot name="heading">Void and reissue {{ $agreement?->number }}?</x-slot>
        <x-slot name="description">Version {{ $agreement?->version }} stays on file as voided. A new version is issued for the renter to sign.</x-slot>
        <label class="flex flex-col gap-1.5">
            <span class="text-label-m font-medium text-ink">Reason</span>
            <textarea wire:model="voidReason" rows="3" class="rounded-[14px] border-[1.5px] border-border-strong bg-surface px-4 py-3 text-admin-body text-ink focus:border-ink focus:outline-none" required></textarea>
        </label>
        @error('voidReason')<p class="text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
        <x-slot name="footerActions">
            <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'void-agreement' })">Cancel</x-filament::button>
            <x-filament::button color="danger" wire:click="voidAndReissue">Void &amp; reissue</x-filament::button>
        </x-slot>
    </x-filament::modal>
</x-filament-panels::page>
