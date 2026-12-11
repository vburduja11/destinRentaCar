{{-- Upload license photo (Figma 05 "Replace photo" tiles). --}}
<div class="mx-auto flex max-w-[720px] flex-col gap-6">
    <div class="flex flex-col gap-2">
        @include('livewire.manage.parts.back', ['number' => $r->number])
        <h1 class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[48px]">Upload a new photo</h1>
        @if ($expired)
            <p class="text-body-m text-ink-secondary">For {{ $d->name }}. {{ $expired === ['insurance'] ? 'Your insurance' : ($expired === ['license'] ? 'Your license' : 'Your license and insurance') }} ends before your trip does. Send a photo of the new {{ count($expired) > 1 ? 'cards' : 'card' }} and the new end date.</p>
        @else
            <p class="text-body-m text-ink-secondary">For {{ $d->name }}. Our team asked for a clearer photo. Make sure every corner is in the picture and the text is sharp.</p>
        @endif
    </div>
    <form wire:submit="save" class="flex flex-col gap-4 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6">
        @if ($expired)
            {{-- The nightly check found a license or policy ending before the trip: the new end date with the new card. --}}
            <div class="grid gap-4 sm:grid-cols-2">
                @if (in_array('license', $expired, true))
                    @include('livewire.booking.parts.field', ['model' => 'expires', 'label' => 'New license expiry date', 'type' => 'date', 'icon' => 'calendar', 'min' => $validFrom, 'check' => 'date-from', 'from' => $validFrom, 'message' => \App\Domain\Drivers\DriverChecks::LICENSE_ENDS])
                @endif
                @if (in_array('insurance', $expired, true))
                    @include('livewire.booking.parts.field', ['model' => 'insuranceExpires', 'label' => 'New policy end date', 'type' => 'date', 'icon' => 'calendar', 'min' => $validFrom, 'check' => 'date-from', 'from' => $validFrom, 'message' => \App\Domain\Drivers\DriverChecks::INSURANCE_ENDS])
                @endif
            </div>
        @endif
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach (['license' => 'Driver’s license', 'insurance' => 'Insurance card'] as $kind => $title)
                @php $model = $kind.'Photo'; @endphp
                <div class="flex flex-col gap-1.5">
                    <div wire:ignore x-data="dropZone(@js($model))" data-max-mb="{{ app(\App\Domain\Drivers\DocumentPhoto::class)->maxMb() }}" data-min-side="{{ app(\App\Domain\Drivers\DocumentPhoto::class)->minShortSide() }}" @dragenter.prevent="over = true" @dragover.prevent="over = true; $event.dataTransfer.dropEffect = 'copy'" @dragleave.prevent="leave($event)" @drop.prevent="drop($event)"
                        :class="file ? 'border-solid border-gulf bg-brand-soft' : (over ? 'border-gulf bg-brand-soft/60' : 'border-dashed border-border-strong bg-subtle')"
                        class="relative flex min-h-[140px] flex-col items-center justify-center gap-1.5 overflow-hidden rounded-[20px] border-[1.5px] p-4 text-center transition-colors duration-200" data-drop="{{ $kind }}">
                        <span class="drc-scan-beam pointer-events-none absolute inset-x-0 top-0 h-8 bg-gradient-to-b from-gulf/0 via-gulf/35 to-gulf/0" :class="scanning && 'is-scanning'" style="--scan-distance: 116px" aria-hidden="true"></span>
                        <span class="flex size-10 items-center justify-center rounded-full bg-surface text-gulf-deep">
                            <template x-if="file && ! scanning"><x-site-check class="drc-check-pop size-5" aria-hidden="true" /></template>
                            <template x-if="! file || scanning"><x-site-upload class="size-5" aria-hidden="true" /></template>
                        </span>
                        <p class="text-label-m font-medium text-ink">{{ $title }} <span class="text-ink-secondary">{{ $kind === 'license' || in_array($kind, $expired, true) ? '' : '(if asked)' }}</span></p>
                        <p class="text-caption font-medium text-ink-secondary" x-show="! file && ! error">Drag and drop or <label class="cursor-pointer text-gulf-deep underline underline-offset-2">browse<input type="file" accept="{{ \App\Domain\Drivers\DocumentPhoto::ACCEPT }}" class="sr-only" @change="take($event.target.files)" aria-label="Choose a new photo of the {{ strtolower($title) }}"></label></p>
                        <p class="text-caption font-medium text-ink-secondary" x-show="file" x-cloak aria-live="polite"><span x-text="scanning ? 'Uploading the photo… ' + progress + '%' : 'Added · ' + file"></span></p>
                        <p class="drc-error text-caption font-medium text-error" x-show="error" x-text="error" x-cloak role="alert"></p>
                    </div>
                    @error($model)<p class="drc-error text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
        <p class="text-caption font-medium text-ink-secondary">Photos are converted to WebP and the originals are not kept. They are stored encrypted and only seen by staff who check them.</p>
        <x-site::button type="submit" class="w-fit" wire:loading.attr="disabled">Send new photo</x-site::button>
    </form>
</div>
