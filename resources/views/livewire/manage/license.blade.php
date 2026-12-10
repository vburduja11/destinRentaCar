{{-- Phone and walk-in bookings: the renter sends the license and insurance card (same fields and photo tiles as Add a driver, Figma 336:690). --}}
<div class="mx-auto flex max-w-[720px] flex-col gap-6">
    <div class="flex flex-col gap-2">
        @include('livewire.manage.parts.back', ['number' => $r->number])
        <h1 class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[48px]">Send your license</h1>
        <p class="text-body-m text-ink-secondary">For booking #{{ $r->number }}. Our team checks your driver’s license and insurance card by hand before pickup and emails you.</p>
    </div>
    <form wire:submit="save" class="flex flex-col gap-5 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6">
        <h2 class="text-h4 font-semibold text-ink">Driver’s license</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            @include('livewire.booking.parts.field', ['model' => 'driver.name', 'label' => 'Legal name', 'autocomplete' => 'name'])
            @include('livewire.booking.parts.field', ['model' => 'driver.dob', 'label' => 'Date of birth', 'type' => 'date', 'icon' => 'calendar'])
            @include('livewire.booking.parts.field', ['model' => 'driver.number', 'label' => 'License number', 'icon' => 'license', 'autocomplete' => 'off'])
            @include('livewire.booking.parts.field', ['model' => 'driver.state', 'label' => 'State or country', 'type' => 'select', 'icon' => 'map-pin', 'options' => $states])
            @include('livewire.booking.parts.field', ['model' => 'driver.expires', 'label' => 'License expiry date', 'type' => 'date', 'icon' => 'calendar'])
            @include('livewire.booking.parts.field', ['model' => 'driver.address', 'label' => 'Home address', 'icon' => 'map-pin', 'autocomplete' => 'street-address'])
        </div>
        <h2 class="text-h4 font-semibold text-ink">Insurance card</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            @include('livewire.booking.parts.field', ['model' => 'driver.insurer', 'label' => 'Insurance company', 'autocomplete' => 'off'])
            @include('livewire.booking.parts.field', ['model' => 'driver.policy', 'label' => 'Policy number', 'autocomplete' => 'off'])
            @include('livewire.booking.parts.field', ['model' => 'driver.insuranceExpires', 'label' => 'Insurance end date (on the card)', 'type' => 'date', 'icon' => 'calendar'])
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
                    @foreach (['license' => 'Driver’s license', 'insurance' => 'Insurance card'] as $kind => $title)
                        @php $model = $kind.'Photo'; @endphp
                        <div class="flex flex-col gap-1.5">
                            <div wire:ignore x-data="dropZone(@js($model))" @dragenter.prevent="over = true" @dragover.prevent="over = true; $event.dataTransfer.dropEffect = 'copy'" @dragleave.prevent="leave($event)" @drop.prevent="drop($event)"
                                :class="file ? 'border-solid border-gulf bg-brand-soft' : (over ? 'border-gulf bg-brand-soft/60' : 'border-dashed border-border-strong bg-subtle')"
                                class="relative flex min-h-[124px] flex-col items-center justify-center gap-1.5 overflow-hidden rounded-[20px] border-[1.5px] p-4 text-center transition-colors duration-200" data-drop="{{ $kind }}">
                                <span class="drc-scan-beam pointer-events-none absolute inset-x-0 top-0 h-8 bg-gradient-to-b from-gulf/0 via-gulf/35 to-gulf/0" :class="scanning && 'is-scanning'" style="--scan-distance: 100px" aria-hidden="true"></span>
                                <span class="flex size-10 items-center justify-center rounded-full bg-surface text-gulf-deep">
                                    <template x-if="file && ! scanning"><x-site-check class="drc-check-pop size-5" aria-hidden="true" /></template>
                                    <template x-if="! file || scanning"><x-site-upload class="size-5" aria-hidden="true" /></template>
                                </span>
                                <p class="text-label-m font-medium text-ink">{{ $title }}</p>
                                <p class="text-caption font-medium text-ink-secondary" x-show="! file && ! error">Drag and drop or <label class="cursor-pointer text-gulf-deep underline underline-offset-2">browse<input type="file" accept="image/*" class="sr-only" @change="take($event.target.files)" aria-label="Choose a photo of the {{ strtolower($title) }}"></label></p>
                                <p class="text-caption font-medium text-ink-secondary" x-show="file" x-cloak aria-live="polite"><span :class="scanning && 'drc-shimmer-text'" x-text="scanning ? 'Uploading the photo… ' + progress + '%' : 'Added · ' + file"></span> <label x-show="! scanning" class="cursor-pointer text-gulf-deep underline underline-offset-2">Replace photo<input type="file" accept="image/*" class="sr-only" @change="take($event.target.files)" aria-label="Replace the photo of the {{ strtolower($title) }}"></label></p>
                                <p class="drc-error text-caption font-medium text-error" x-show="error" x-text="error" x-cloak role="alert"></p>
                            </div>
                            @error($model)<p class="drc-error text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
        </div>
        <p class="text-caption font-medium text-ink-secondary">Photos are converted to WebP and the originals are not kept. They are stored encrypted and only seen by staff who check them.</p>
        <label class="flex items-start gap-3 text-body-s text-ink">
            <input type="checkbox" wire:model="consent" class="mt-0.5 size-5 shrink-0 rounded-md accent-ink" @error('consent') aria-invalid="true" @enderror>
            <span>I agree that staff can view these license and insurance photos to check them.</span>
        </label>
        @error('consent')<p class="drc-error -mt-2 text-label-s font-medium text-error">{{ $message }}</p>@enderror
        <x-site::button type="submit" class="w-fit" wire:loading.attr="disabled">Send for checking</x-site::button>
    </form>
</div>
