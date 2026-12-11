{{--
  Step 4 · Drivers (Figma 314:1902, states 315:1877). Staff check every license by hand.
  Photos upload as soon as they are chosen (Livewire temporary upload); Next stores them as encrypted WebP on a private disk.
--}}
@php
    use App\Support\Money;
    $states = ['Alabama','Alaska','Arizona','Arkansas','California','Colorado','Connecticut','Delaware','District of Columbia','Florida','Georgia','Hawaii','Idaho','Illinois','Indiana','Iowa','Kansas','Kentucky','Louisiana','Maine','Maryland','Massachusetts','Michigan','Minnesota','Mississippi','Missouri','Montana','Nebraska','Nevada','New Hampshire','New Jersey','New Mexico','New York','North Carolina','North Dakota','Ohio','Oklahoma','Oregon','Pennsylvania','Rhode Island','South Carolina','South Dakota','Tennessee','Texas','Utah','Vermont','Virginia','Washington','West Virginia','Wisconsin','Wyoming'];
    $states = array_merge(array_map(fn ($s) => $s.', USA', $states), ['Canada', 'Mexico', 'Another country']);
    $policy = app(\App\Domain\Settings\Policy::class);
    $driverFee = $policy->get('drivers.additional_driver_fee_cents');
    $driverPer = $policy->get('drivers.additional_driver_fee_per') === 'trip' ? 'per driver' : 'per driver per day';
    $maxDrivers = $policy->get('drivers.max_additional_drivers');
    // fix/input-validation: dates and limits for the instant checks (the server checks the same).
    $checks = app(\App\Domain\Drivers\DriverChecks::class);
    $validFrom = $checks->validFrom(\App\Support\LocalTime::toUtc($this->returnAt))->toDateString();
    $today = \App\Support\LocalTime::fromUtc(now())->toDateString();
    $latestDob = \App\Support\LocalTime::fromUtc(\App\Support\LocalTime::toUtc($this->pickupAt))->subYears($checks->minimumAge())->toDateString();
    [$numberMin, $numberMax] = $checks->licenseLength();
    $warnings = $this->driverWarnings;
@endphp
<div class="flex flex-col gap-5">
    <div class="flex flex-col gap-1.5">
        <p class="hidden text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep lg:block">Step {{ $stepNumber }} of 8 · Drivers</p>
        <h1 class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[48px] lg:leading-[52px]">Who is driving?</h1>
        <p class="text-body-s text-ink-secondary">The main renter must be at the counter at pickup with this license.</p>
    </div>

    <section class="flex flex-col gap-4 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6" aria-labelledby="renter-title">
        <h2 id="renter-title" class="text-h4 font-semibold text-ink">Renter details</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            @include('livewire.booking.parts.field', ['model' => 'renter.name', 'label' => 'Legal name (as on license)', 'autocomplete' => 'name', 'check' => 'name', 'maxlength' => 120])
            @include('livewire.booking.parts.field', ['model' => 'renter.dob', 'label' => 'Date of birth', 'type' => 'date', 'icon' => 'calendar', 'autocomplete' => 'bday', 'max' => $latestDob, 'check' => 'date-until', 'until' => $latestDob, 'message' => 'Main driver must be '.$checks->minimumAge().' or older', 'warning' => $this->youngDriverNotice])
            @include('livewire.booking.parts.field', ['model' => 'renter.email', 'label' => 'Email', 'type' => 'email', 'icon' => 'message', 'autocomplete' => 'email', 'inputmode' => 'email', 'check' => 'email', 'maxlength' => 160])
            @include('livewire.booking.parts.field', ['model' => 'renter.phone', 'label' => 'Mobile phone', 'type' => 'tel', 'icon' => 'phone', 'autocomplete' => 'tel-national', 'inputmode' => 'tel', 'check' => 'phone', 'maxlength' => 30])
            {{-- Home address as on the license, split so the agreement shows the city (owner, Dec 10). --}}
            @include('livewire.booking.parts.field', ['model' => 'renter.address', 'label' => 'Street address (as on driver’s license)', 'icon' => 'home', 'autocomplete' => 'address-line1', 'wide' => true, 'maxlength' => 120])
            @include('livewire.booking.parts.field', ['model' => 'renter.city', 'label' => 'City', 'icon' => 'map-pin', 'autocomplete' => 'address-level2', 'maxlength' => 80])
            @include('livewire.booking.parts.field', ['model' => 'renter.homeState', 'label' => 'State or country', 'type' => 'select', 'icon' => 'map-pin', 'options' => $states])
            @include('livewire.booking.parts.field', ['model' => 'renter.zip', 'label' => 'ZIP code', 'icon' => 'map-pin', 'autocomplete' => 'postal-code', 'maxlength' => 12])
        </div>
        <h3 class="pt-1 text-label-l font-semibold text-ink">Your car insurance</h3>
        <div class="grid gap-4 sm:grid-cols-2">
            @include('livewire.booking.parts.field', ['model' => 'renter.insurer', 'label' => 'Insurance company', 'icon' => 'file', 'autocomplete' => 'off', 'maxlength' => 120])
            @include('livewire.booking.parts.field', ['model' => 'renter.policy', 'label' => 'Policy number', 'icon' => 'file', 'autocomplete' => 'off', 'check' => 'policy', 'maxlength' => 60])
            @include('livewire.booking.parts.field', ['model' => 'renter.insured', 'label' => 'Name on the policy', 'autocomplete' => 'off', 'check' => 'name', 'maxlength' => 120, 'warning' => $warnings['insured_name'] ?? null])
            @include('livewire.booking.parts.field', ['model' => 'renter.insuranceExpires', 'label' => 'Policy end date', 'type' => 'date', 'icon' => 'calendar', 'min' => $validFrom, 'check' => 'date-from', 'from' => $validFrom, 'message' => \App\Domain\Drivers\DriverChecks::INSURANCE_ENDS])
        </div>
    </section>

    <section class="flex flex-col gap-4 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6" aria-labelledby="license-title">
        <h2 id="license-title" class="text-h4 font-semibold text-ink">Driver license</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            @include('livewire.booking.parts.field', ['model' => 'license.name', 'label' => 'Name on the license', 'autocomplete' => 'off', 'check' => 'name', 'maxlength' => 120, 'warning' => $warnings['license_name'] ?? null])
            @include('livewire.booking.parts.field', ['model' => 'license.number', 'label' => 'License number', 'icon' => 'file', 'autocomplete' => 'off', 'check' => 'license', 'min' => $numberMin, 'max' => $numberMax, 'maxlength' => 40])
            @include('livewire.booking.parts.field', ['model' => 'license.state', 'label' => 'State or country', 'type' => 'select', 'icon' => 'map-pin', 'options' => $states])
            @include('livewire.booking.parts.field', ['model' => 'license.issued', 'label' => 'Issue date', 'type' => 'date', 'icon' => 'calendar', 'optional' => true, 'max' => $today, 'check' => 'date-until', 'until' => $today, 'message' => 'The issue date cannot be in the future.'])
            @include('livewire.booking.parts.field', ['model' => 'license.expires', 'label' => 'Expiry date', 'type' => 'date', 'icon' => 'calendar', 'min' => $validFrom, 'check' => 'date-from', 'from' => $validFrom, 'message' => \App\Domain\Drivers\DriverChecks::LICENSE_ENDS])
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach (['license' => 'Driver’s license', 'insurance' => 'Insurance card'] as $kind => $title)
                @php($model = $kind.'Photo')
                <div class="flex flex-col gap-1.5">
                    <div wire:ignore x-data="dropZone(@js($model), @js($this->hasPhoto($kind) ? $title : null))" data-max-mb="{{ app(\App\Domain\Drivers\DocumentPhoto::class)->maxMb() }}" data-min-side="{{ app(\App\Domain\Drivers\DocumentPhoto::class)->minShortSide() }}" @dragenter.prevent="over = true" @dragover.prevent="over = true; $event.dataTransfer.dropEffect = 'copy'" @dragleave.prevent="leave($event)" @drop.prevent="drop($event)"
                        :class="file ? 'border-solid border-gulf bg-brand-soft' : (over ? 'border-gulf bg-brand-soft/60' : 'border-dashed border-border-strong bg-subtle')"
                        class="relative flex min-h-[124px] flex-col items-center justify-center gap-1.5 overflow-hidden rounded-[20px] border-[1.5px] p-4 text-center transition-colors duration-200" data-drop="{{ $kind }}">
                        <span class="drc-scan-beam pointer-events-none absolute inset-x-0 top-0 h-8 bg-gradient-to-b from-gulf/0 via-gulf/35 to-gulf/0" :class="scanning && 'is-scanning'" style="--scan-distance: 100px" aria-hidden="true"></span>
                        <span class="flex size-10 items-center justify-center rounded-full bg-surface text-gulf-deep">
                            <template x-if="file && ! scanning"><x-site-check class="drc-check-pop size-5" aria-hidden="true" /></template>
                            <template x-if="! file || scanning"><x-site-plus class="size-5" aria-hidden="true" /></template>
                        </span>
                        <p class="text-label-m font-medium text-ink">{{ $title }}</p>
                        <p class="text-caption font-medium text-ink-secondary" x-show="! file && ! error">Drag and drop or <label class="cursor-pointer text-gulf-deep underline underline-offset-2">browse<input type="file" accept="{{ \App\Domain\Drivers\DocumentPhoto::ACCEPT }}" class="sr-only" @change="take($event.target.files)" aria-label="Choose a photo of your {{ strtolower($title) }}"></label> · photo</p>
                        <p class="text-caption font-medium text-ink-secondary" x-show="file" x-cloak aria-live="polite"><span :class="scanning && 'drc-shimmer-text'" x-text="scanning ? 'Uploading the photo… ' + progress + '%' : 'Added · ' + file">{{ $this->hasPhoto($kind) ? 'Added · '.$title : '' }}</span> <label x-show="! scanning" class="cursor-pointer text-gulf-deep underline underline-offset-2">Replace<input type="file" accept="{{ \App\Domain\Drivers\DocumentPhoto::ACCEPT }}" class="sr-only" @change="take($event.target.files)" aria-label="Replace the photo of your {{ strtolower($title) }}"></label></p>
                        <p class="drc-error text-caption font-medium text-error" x-show="error" x-text="error" x-cloak role="alert"></p>
                    </div>
                    @error($model)<p class="drc-error text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
        {{-- Continue on your phone (spec 03, QA BUG-13): computers only; the phone opens the same held car. --}}
        @if ($phoneLink = $this->phoneLink())
            <div class="hidden items-center gap-4 rounded-[20px] border border-border bg-surface p-4 lg:flex">
                <div class="size-[104px] shrink-0 rounded-xl bg-white p-1 text-ink [&_svg]:size-full" role="img" aria-label="QR code: scan it with your phone camera">{!! app(\App\Domain\Reservations\PhoneHandoff::class)->qrSvg($phoneLink) !!}</div>
                <div class="flex flex-col gap-1">
                    <p class="text-label-m font-semibold text-ink">Continue on your phone</p>
                    <p class="text-body-s text-ink-secondary">Scan with your phone camera to take the license photos there. Your car stays held. The link works for {{ \App\Domain\Reservations\PhoneHandoff::MINUTES }} minutes.</p>
                </div>
            </div>
        @endif
        <div class="flex gap-3 rounded-2xl bg-info-bg px-4 py-3.5">
            <x-site-info class="mt-0.5 size-5 shrink-0 text-info" aria-hidden="true" />
            <p class="text-body-s text-ink"><span class="block font-medium text-info">Our team checks your license by hand</span>{{ app(\App\Domain\Drivers\DriverReview::class)->waitingMessage() }} We email you when it is approved or if we need a new photo.</p>
        </div>
        <p class="text-caption font-medium text-ink-secondary">Photos are converted to WebP and the originals are not kept. They are stored encrypted and only seen by staff who check them.</p>
        {{-- Honeypot (Notion I8): people never see or fill it. --}}
        <div class="relative"><div class="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true"><label>Leave this empty<input type="text" wire:model="website" tabindex="-1" autocomplete="off"></label></div></div>
        <label class="flex items-start gap-3 text-body-s text-ink">
            <input type="checkbox" wire:model="consent" class="mt-0.5 size-5 shrink-0 rounded-md accent-ink" @error('consent') aria-invalid="true" aria-describedby="consent-err" @enderror>
            <span>I agree that {{ $business->name() }} staff can view my license and insurance photos to check them.</span>
        </label>
        @error('consent')<p id="consent-err" class="drc-error -mt-2 text-label-s font-medium text-error">{{ $message }}</p>@enderror
    </section>

    <section class="flex flex-wrap items-center gap-4 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6" aria-labelledby="drivers-title">
        <div class="min-w-0 flex-1">
            <h2 id="drivers-title" class="text-h4 font-semibold text-ink">Additional drivers</h2>
            <p class="mt-1 text-body-s text-ink-secondary">@if (is_int($driverFee)){{ Money::format($driverFee) }} {{ $driverPer }}.@else Price on request.@endif Each extra driver shows their own license at pickup and must meet the same age rules.</p>
            @error('additional_drivers')<p class="drc-error mt-1 text-label-s font-medium text-error">{{ $message }}</p>@enderror
        </div>
        @if ($additionalDrivers > 0)
            <div class="flex items-center gap-1 rounded-full border border-border p-1" role="group" aria-label="Additional drivers">
                <button type="button" wire:click="removeDriver" class="drc-press flex size-10 items-center justify-center rounded-full bg-brand-soft text-gulf-deep" aria-label="One less driver"><x-site-minus class="size-5" aria-hidden="true" /></button>
                <span class="w-8 text-center text-label-m font-medium tabular-nums" aria-live="polite">{{ $additionalDrivers }}</span>
                <button type="button" wire:click="addDriver" @disabled(is_int($maxDrivers) && $additionalDrivers >= $maxDrivers) class="drc-press flex size-10 items-center justify-center rounded-full bg-brand-soft text-gulf-deep disabled:opacity-40" aria-label="One more driver"><x-site-plus class="size-5" aria-hidden="true" /></button>
            </div>
        @else
            <button type="button" wire:click="addDriver" class="drc-press flex h-11 items-center gap-2 rounded-full border-[1.5px] border-border-strong px-5 text-button-m font-semibold text-ink hover:bg-subtle">Add a driver<x-site-arrow-right class="size-5" aria-hidden="true" /></button>
        @endif
    </section>
</div>
