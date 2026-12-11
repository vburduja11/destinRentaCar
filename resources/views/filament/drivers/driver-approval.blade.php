{{-- Figma A10 Driver approval — one at a time (395:3759). Photos load through short-lived signed links; each load is logged. --}}
@php
    $driver = $this->current();
@endphp
<x-filament-panels::page>
    @if ($driver === null)
        <div class="drc-card flex flex-col items-center gap-2 p-12 text-center">
            <span class="flex size-14 items-center justify-center rounded-full bg-brand-soft text-gulf-deep"><x-filament::icon icon="drc-check" class="size-7" /></span>
            <p class="text-h4 font-semibold text-ink">No licenses waiting</p>
            <p class="text-label-m text-ink-secondary">New online bookings show up here as soon as they are paid.</p>
        </div>
    @else
        @php
            $trip = $this->nextTrip($driver);
            $license = $driver->image('license');
            $insurance = $driver->image('insurance');
            $soon = $trip !== null && $trip->pickup_at->lessThanOrEqualTo(now()->addHours(48));
            $expiresBeforeReturn = $trip !== null && $driver->license_expires->lessThan($trip->return_at);
            $insuranceEndsEarly = $trip !== null && $driver->insurance_expires !== null && $driver->insurance_expires->lessThan($trip->return_at);
            $min = $this->minimumAge();
            $tooYoung = $trip !== null && is_int($min) && $driver->age($trip->pickup_at) < $min;
        @endphp
        <div class="flex flex-col gap-5" wire:key="driver-{{ $driver->id }}">
            <section class="drc-card flex flex-wrap items-center gap-4 p-5" aria-labelledby="driver-name">
                <span class="flex size-[52px] shrink-0 items-center justify-center rounded-full bg-brand-soft text-ink"><x-filament::icon icon="drc-customers" class="size-6" /></span>
                <div class="min-w-0 flex-1">
                    <h2 id="driver-name" class="text-h3 font-semibold text-ink">{{ $driver->name }}</h2>
                    <p class="text-admin-body text-ink-secondary">
                        {{ $trip?->pivot?->role === 'additional' ? 'Additional driver' : 'Main driver' }}
                        @if ($trip) · <x-booking-link :number="$trip->number" /> · pickup {{ $this->when($trip->pickup_at) }}@endif
                        @if ($driver->submitted_at) · uploaded {{ \App\Support\LocalTime::fromUtc($driver->submitted_at)->format('g:i A') }}@endif
                    </p>
                </div>
                @if ($soon)
                    <x-status-badge tone="warning" label="Due before pickup" />
                @endif
            </section>

            <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_380px]">
                <section class="drc-card flex flex-col gap-5 p-5" aria-label="License and insurance">
                    <div class="grid gap-3.5 sm:grid-cols-2">
                        @foreach ([['Driver’s license', $license, 'drc-customers'], ['Insurance card', $insurance, 'drc-lock']] as [$title, $image, $icon])
                            <figure class="flex flex-col gap-2" x-data="{ zoom: false }">
                                <button type="button" @click="zoom = true" @disabled(! $image)
                                    class="flex h-[190px] items-center justify-center overflow-hidden rounded-[14px] border border-border bg-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold disabled:cursor-default"
                                    aria-label="{{ $image ? 'Zoom: '.$title : $title.' not uploaded' }}">
                                    @if ($image)
                                        <img src="{{ $this->imageUrl($image->id, $image->public_id) }}" alt="{{ $title }} of {{ $driver->name }}" class="size-full object-contain" referrerpolicy="no-referrer">
                                    @else
                                        <span class="flex flex-col items-center gap-2 text-label-s text-ink-muted"><x-filament::icon :icon="$icon" class="size-7" />Not uploaded</span>
                                    @endif
                                </button>
                                <figcaption class="flex items-start gap-2">
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-label-m font-medium text-ink">{{ $title }}</span>
                                        @if ($image)
                                            <span class="block text-caption text-ink-secondary">{{ $image->displayName() }} · {{ $image->views->count() }} {{ \Illuminate\Support\Str::plural('view', $image->views->count()) }} logged</span>
                                        @endif
                                    </span>
                                    @if ($image)
                                        <button type="button" @click="zoom = true" class="text-label-s font-semibold text-gulf-deep hover:underline">Zoom</button>
                                    @endif
                                </figcaption>
                                @if ($image)
                                    <template x-teleport="body">
                                        <div x-show="zoom" x-cloak x-transition.opacity @keydown.escape.window="zoom = false" class="fixed inset-0 z-50 flex items-center justify-center bg-ink/80 p-6" role="dialog" aria-modal="true" aria-label="{{ $title }}">
                                            <template x-if="zoom">
                                                <img src="{{ $this->imageUrl($image->id, $image->public_id) }}" alt="{{ $title }} of {{ $driver->name }}, large" class="max-h-full max-w-full rounded-[14px] bg-surface object-contain" referrerpolicy="no-referrer">
                                            </template>
                                            <button type="button" @click="zoom = false" x-init="$watch('zoom', v => v && $nextTick(() => $el.focus()))" class="absolute right-6 top-6 rounded-full bg-surface px-4 py-2 text-label-m font-semibold text-ink">Close</button>
                                        </div>
                                    </template>
                                @endif
                            </figure>
                        @endforeach
                    </div>

                    <dl class="flex flex-col">
                        @foreach (array_filter([
                            'Name on booking' => $driver->name,
                            // fix/input-validation: typed by the renter; a difference is flagged, never blocked.
                            'Name on license' => $driver->license_name ? $driver->license_name.(in_array('license_name', $driver->review_flags ?? [], true) ? ' · does not match the booking' : '') : null,
                            'Date of birth' => $driver->maskedDob().($tooYoung ? ' · under the minimum age' : ''),
                            'License' => $driver->maskedLicense().' · '.$driver->license_state,
                            'Issued / expires' => ($driver->license_issued ? $driver->license_issued->format('M j, Y').' → ' : 'Expires ').$driver->license_expires->format('M j, Y').($expiresBeforeReturn ? ' · ends before the return' : ''),
                            'Home address' => $driver->address,
                            'Insurance' => $driver->insurer ? $driver->insurer.($driver->maskedPolicy() ? ' · policy '.$driver->maskedPolicy() : '') : 'Not given',
                            'Name on policy' => $driver->insured_name ? $driver->insured_name.(in_array('insured_name', $driver->review_flags ?? [], true) ? ' · does not match a driver' : '') : null,
                            'Insurance ends' => $driver->insurance_expires ? $driver->insurance_expires->format('M j, Y').($insuranceEndsEarly ? ' · ends before the return' : '') : 'Not recorded yet',
                        ], fn ($v) => $v !== null) as $label => $value)
                            <div class="flex gap-4 border-b border-border py-2.5 last:border-b-0">
                                <dt class="w-[130px] shrink-0 text-label-m text-ink-secondary">{{ $label }}</dt>
                                @php($bad = str_contains($value, 'under the minimum') || str_contains($value, 'ends before') || str_contains($value, 'does not match'))
                                <dd @class(['text-label-m font-medium', 'text-error' => $bad, 'text-ink' => ! $bad])>{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>

                    {{-- Read the end date off the insurance card. --}}
                    <form wire:submit="saveInsuranceExpiry" class="flex flex-wrap items-end gap-2">
                        <label class="flex flex-col gap-1 text-label-s font-medium text-ink">Insurance card ends
                            <input type="date" wire:model="insuranceExpires" class="h-10 rounded-lg border border-border bg-surface px-3 text-label-m text-ink" @error('insuranceExpires') aria-invalid="true" @enderror>
                        </label>
                        <button type="submit" class="h-10 rounded-full border-[1.5px] border-border-strong bg-surface px-4 text-label-m font-medium text-ink hover:bg-subtle">Save date</button>
                        @error('insuranceExpires')<p class="w-full text-label-s text-error">{{ $message }}</p>@enderror
                    </form>

                    <p class="flex gap-2.5 rounded-2xl bg-info-bg px-4 py-3 text-label-s font-medium text-info">
                        <x-filament::icon icon="drc-lock" class="mt-0.5 size-4 shrink-0" />
                        Photos are shown only here through a private link. Every view is logged. Stored as WebP; originals are not kept.
                    </p>
                </section>

                <section class="drc-card flex flex-col gap-4 p-5 xl:min-h-full" aria-labelledby="checklist-title">
                    <h2 id="checklist-title" class="text-h4 font-semibold text-ink">Checklist</h2>
                    <fieldset class="flex flex-col gap-3">
                        <legend class="sr-only">Checks before approving</legend>
                        @foreach ($this->checklist() as $key => $label)
                            <label class="flex min-h-8 cursor-pointer items-center gap-3 text-admin-body text-ink">
                                <input type="checkbox" wire:model="checks.{{ $key }}" class="size-6 shrink-0 rounded-md border-[1.5px] border-border-strong accent-ink" @disabled(! $this->canDecide())>
                                {{ $label }}
                            </label>
                        @endforeach
                    </fieldset>
                    @error('checks')<p class="text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
                    <p class="flex flex-wrap items-center gap-2 text-label-s text-ink-secondary">
                        Minimum age: {{ is_int($min) ? $min : 'not set' }}
                        <x-policy-label key="drivers.min_age" />
                    </p>

                    <div class="mt-auto flex flex-col gap-3 pt-6">
                        @if ($this->canDecide())
                            <button type="button" wire:click="approve" wire:loading.attr="disabled" class="drc-btn-primary flex h-[52px] items-center justify-center gap-2 rounded-full bg-ink text-button-m font-semibold text-white hover:bg-gulf-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold">
                                Approve driver <x-filament::icon icon="drc-arrow-right" class="size-5" />
                            </button>
                            <button type="button" x-on:click="$wire.set('reason', '', false); $dispatch('open-modal', { id: 'driver-reason' }); $wire.$set('reasonFor', 'photo', false)" class="flex h-[52px] items-center justify-center rounded-full border-[1.5px] border-border-strong bg-surface text-button-m font-semibold text-ink hover:bg-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold">
                                Ask for a new photo
                            </button>
                            <button type="button" x-on:click="$wire.set('reason', '', false); $dispatch('open-modal', { id: 'driver-reason' }); $wire.$set('reasonFor', 'reject', false)" class="flex h-[52px] items-center justify-center rounded-full bg-error text-button-m font-semibold text-white hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold">
                                Reject with reason
                            </button>
                        @else
                            <p class="rounded-2xl bg-subtle px-4 py-3 text-label-m text-ink-secondary">{{ $this->approverLine() }}</p>
                        @endif
                    </div>
                </section>
            </div>
        </div>

        <x-filament::modal id="driver-reason" width="lg">
            <x-slot name="heading">{{ $reasonFor === 'reject' ? 'Reject this driver?' : 'Ask for a new photo' }}</x-slot>
            <x-slot name="description">{{ $reasonFor === 'reject' ? 'The booking keeps the reason. You can still offer another driver before refunding.' : 'Say what to fix, for example "The photo is blurry" or "Show the back of the card".' }}</x-slot>
            <label class="flex flex-col gap-1.5">
                <span class="text-label-m font-medium text-ink">Reason</span>
                <textarea wire:model="reason" rows="3" class="rounded-[14px] border-[1.5px] border-border-strong bg-surface px-4 py-3 text-admin-body text-ink focus:border-ink focus:outline-none" required></textarea>
            </label>
            @error('reason')<p class="text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
            <x-slot name="footerActions">
                <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'driver-reason' })">Cancel</x-filament::button>
                @if ($reasonFor === 'reject')
                    <x-filament::button color="danger" wire:click="reject">Reject driver</x-filament::button>
                @else
                    <x-filament::button wire:click="askForNewPhoto">Ask for a new photo</x-filament::button>
                @endif
            </x-slot>
        </x-filament::modal>
    @endif
</x-filament-panels::page>
