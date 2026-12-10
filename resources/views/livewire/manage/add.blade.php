{{-- Figma 336:690 "05 Add driver, extras & license photo". --}}
@php
    use App\Support\Money;
    $q = $this->quote;
    $states = ['Alabama','Alaska','Arizona','Arkansas','California','Colorado','Connecticut','Delaware','District of Columbia','Florida','Georgia','Hawaii','Idaho','Illinois','Indiana','Iowa','Kansas','Kentucky','Louisiana','Maine','Maryland','Massachusetts','Michigan','Minnesota','Mississippi','Missouri','Montana','Nebraska','Nevada','New Hampshire','New Jersey','New Mexico','New York','North Carolina','North Dakota','Ohio','Oklahoma','Oregon','Pennsylvania','Rhode Island','South Carolina','South Dakota','Tennessee','Texas','Utah','Vermont','Virginia','Washington','West Virginia','Wisconsin','Wyoming'];
    $states = array_merge(array_map(fn ($s) => $s.', USA', $states), ['Canada', 'Mexico', 'Another country']);
    $per = ['per_trip' => 'per trip', 'per_day' => 'per day', 'per_day_capped' => 'per day'][$addonPricing] ?? null;
    $rows = [];
    if ($q) {
        $old = collect($r->quote['lines'] ?? []);
        foreach ($q->quote->lines as $line) {
            if (! in_array($line->kind, ['addon', 'additional_driver'], true)) {
                continue;
            }
            $before = (int) $old->where('kind', $line->kind)->where('label', $line->label)->sum('amount_cents');
            if ($line->amountCents > $before) {
                $rows[] = [$line->kind === 'additional_driver' ? ($driver['name'] !== '' ? $driver['name'] : 'New driver').' · '.$r->days.' '.str('day')->plural($r->days) : $line->label, $line->amountCents - $before];
            }
        }
    }
@endphp
<div class="mx-auto flex max-w-[1120px] flex-col gap-6">
    <div class="flex flex-col gap-2">
        @include('livewire.manage.parts.back', ['number' => $r->number])
        <h1 class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[48px]">{{ $only === 'extras' && ! $withDriver ? 'Add extras' : 'Add a driver or extras' }}</h1>
        <p class="text-body-m text-ink-secondary">Changes are paid in full when you save them. A new driver’s license is checked by our team by hand.</p>
    </div>

    <div class="grid grid-cols-[minmax(0,1fr)] items-start gap-6 lg:grid-cols-[minmax(0,1fr)_400px]">
        <section class="flex flex-col gap-4 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6" aria-labelledby="m-new-driver">
            <div class="flex items-center justify-between gap-3">
                <h2 id="m-new-driver" class="text-h3 font-semibold text-ink">New driver</h2>
                @if ($slotFree)
                    <button type="button" wire:click="toggleDriver" class="text-label-m font-semibold text-gulf-deep hover:underline">{{ $withDriver ? 'No driver, extras only' : 'Add a driver' }}</button>
                @endif
            </div>
            @if (! $slotFree)
                <p class="text-body-m text-ink-secondary">This booking already has the most drivers allowed. Call us if you need to swap one.</p>
            @elseif (! $withDriver)
                <p class="text-body-m text-ink-secondary">Anyone else driving must be added before pickup, with their license.</p>
            @else
                <div class="grid gap-4 sm:grid-cols-2">
                    @include('livewire.booking.parts.field', ['model' => 'driver.name', 'label' => 'Legal name', 'autocomplete' => 'off'])
                    @include('livewire.booking.parts.field', ['model' => 'driver.dob', 'label' => 'Date of birth', 'type' => 'date', 'icon' => 'calendar'])
                    @include('livewire.booking.parts.field', ['model' => 'driver.number', 'label' => 'License number', 'icon' => 'license', 'autocomplete' => 'off'])
                    @include('livewire.booking.parts.field', ['model' => 'driver.state', 'label' => 'State or country', 'type' => 'select', 'icon' => 'map-pin', 'options' => $states])
                    @include('livewire.booking.parts.field', ['model' => 'driver.expires', 'label' => 'License expiry date', 'type' => 'date', 'icon' => 'calendar'])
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
                                <p class="text-label-m font-medium text-ink">{{ $title }}@unless ($kind === 'license' || $insuranceRequired) <span class="text-ink-secondary">(optional)</span>@endunless</p>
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
                <p class="flex flex-wrap items-center gap-2 text-caption text-ink-secondary">{{ is_int($driverFee) ? Money::format($driverFee).($driverPer === 'trip' ? ' per trip' : ' per day').' for each extra driver' : 'Extra driver fee on request' }} @unless (is_int($driverFee))<x-policy-label variant="price_tbc" />@endunless</p>
            @endif
        </section>

        <div class="flex flex-col gap-6">
            <section class="flex flex-col gap-4 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6" aria-labelledby="m-add-extras">
                <h2 id="m-add-extras" class="text-h3 font-semibold text-ink">Add extras</h2>
                <ul class="flex flex-col">
                    @foreach ($this->extras as $row)
                        @php $a = $row['addon']; $qty = $more[$a->id] ?? 0; $full = $row['room'] !== null && $qty >= $row['room']; @endphp
                        <li wire:key="m-x-{{ $a->id }}" class="flex items-center gap-3 border-t border-border py-3 first:border-0 first:pt-0">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-soft text-gulf-deep">@include('livewire.booking.parts.addon-icon', ['icon' => $a->icon, 'class' => 'size-5'])</span>
                            <div class="min-w-0 flex-1">
                                <p class="text-body-m font-medium text-ink">{{ $a->name }}</p>
                                <p class="text-caption text-ink-secondary">@if ($a->price_cents !== null && $per){{ Money::format($a->price_cents) }} {{ $per }}@else Price on request @endif{{ $row['booked'] ? ' · '.$row['booked'].' booked' : '' }}</p>
                            </div>
                            <div class="flex items-center gap-1 rounded-full border border-border p-1" role="group" aria-label="{{ $a->name }}: how many more">
                                <button type="button" wire:click="remove({{ $a->id }})" @disabled($qty === 0) class="drc-press flex size-9 items-center justify-center rounded-full bg-brand-soft text-gulf-deep disabled:opacity-40" aria-label="One less {{ $a->name }}"><x-site-minus class="size-4" aria-hidden="true" /></button>
                                <span class="w-6 text-center text-label-m font-medium tabular-nums" aria-live="polite">{{ $qty }}</span>
                                <button type="button" wire:click="add({{ $a->id }})" @disabled($full) class="drc-press flex size-9 items-center justify-center rounded-full bg-brand-soft text-gulf-deep disabled:opacity-40" aria-label="One more {{ $a->name }}"><x-site-plus class="size-4" aria-hidden="true" /></button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>

            @include('livewire.manage.parts.price-change', ['quote' => $q, 'title' => 'Your changes', 'rows' => $rows, 'empty' => 'Add a driver or an extra to see the price.', 'instant' => $instant, 'card' => $card, 'saveLabel' => 'Save changes'])
        </div>
    </div>
</div>
