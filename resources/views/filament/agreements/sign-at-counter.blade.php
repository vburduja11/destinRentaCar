{{-- Figma A08 iPad · Agreement — sign at counter (391:3011). --}}
@php
    use App\Domain\Agreements\AgreementSigning;
    $agreement = $this->agreement();
    $renter = $agreement->reservation->customer?->name;
    $policy = app(\App\Domain\Settings\Policy::class);
    $pad = fn (string $model, string $title, string $hint) => compact('model', 'title', 'hint');
@endphp
<x-filament-panels::page>
    <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_380px]">
        <section class="drc-card flex flex-col gap-3 p-4" aria-labelledby="key-terms">
            <h2 id="key-terms" class="text-h4 font-semibold text-ink">Key terms · renter initials each one</h2>
            @foreach (AgreementSigning::KEY_TERMS as $key => [$label, $rule])
                @php $value = $initials[$key] ?? null; @endphp
                <div wire:key="term-{{ $key }}" class="flex flex-col gap-1">
                    <div class="flex items-center gap-4 rounded-[14px] bg-subtle px-3 py-3">
                        <div class="flex min-w-0 flex-1 flex-col items-start gap-1.5">
                            <span class="text-label-m font-medium text-ink">{{ AgreementSigning::termLabel($key) }}</span>
                            @unless ($policy->isApproved($rule))<x-policy-label variant="needs_approval" />@endunless
                        </div>
                        <button type="button" wire:click="initial('{{ $key }}')" aria-pressed="{{ $value ? 'true' : 'false' }}"
                            aria-label="{{ $value ? 'Initialed '.$value.': '.AgreementSigning::termLabel($key).'. Tap to undo' : 'Renter initials: '.AgreementSigning::termLabel($key) }}"
                            @class([
                                'h-[46px] w-[72px] shrink-0 rounded-xl border-[1.5px] text-label-m font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold',
                                'border-gulf-deep bg-surface text-gulf-deep' => $value,
                                'border-dashed border-border-strong bg-surface text-ink-secondary' => ! $value,
                                'border-error' => $errors->has('initials.'.$key),
                            ])>{{ $value ?: 'Initial' }}</button>
                    </div>
                    @error('initials.'.$key)<p class="px-1 text-label-s font-medium text-error">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <label class="mt-1 flex items-center gap-3 text-admin-body text-ink">
                <input type="checkbox" wire:model="checkedCar" class="size-5 rounded border-border-strong text-ink accent-ink focus:ring-gold">
                I checked the car and the damage marked at pickup
            </label>
            @error('checkedCar')<p class="text-label-s font-medium text-error">{{ $message }}</p>@enderror
            <label class="flex items-center gap-3 text-admin-body text-ink">
                <input type="checkbox" wire:model="copyByEmail" class="size-5 rounded border-border-strong text-ink accent-ink focus:ring-gold">
                I got a copy of the full agreement by email
            </label>
        </section>

        <div class="flex flex-col gap-4">
            @foreach ([['renterSignature', 'Renter · '.$renter], ['clerkSignature', 'Clerk · '.auth()->user()?->name]] as [$model, $title])
                <section class="drc-card flex flex-col gap-2 p-4" x-data="signaturePad('{{ $model }}')" aria-label="{{ $title }}">
                    <h2 class="text-label-m font-medium text-ink">{{ $title }}</h2>
                    <div class="relative rounded-[14px] border-[1.5px] border-dashed {{ $errors->has($model) ? 'border-error' : 'border-border-strong' }} bg-subtle">
                        <canvas x-ref="canvas" wire:ignore width="600" height="200" class="block h-auto w-full touch-none text-ink" role="img" aria-label="Signature pad: {{ $title }}"></canvas>
                        <p x-show="empty" class="pointer-events-none absolute inset-0 flex items-center justify-center text-admin-body text-ink-secondary">Sign here with a finger</p>
                        <div class="pointer-events-none absolute inset-x-[7%] bottom-[22%] border-t border-border-strong" aria-hidden="true"></div>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-caption" :class="empty ? 'text-ink-secondary' : 'text-success'" x-text="empty ? 'Waiting' : 'Signed'"></span>
                        <button type="button" x-on:click="clear()" class="text-label-s font-medium text-gulf-deep hover:underline">Clear</button>
                    </div>
                    @error($model)<p class="text-label-s font-medium text-error">{{ $message }}</p>@enderror
                </section>
            @endforeach
            <x-filament::button size="xl" wire:click="finish" icon="drc-arrow-right" icon-position="after" class="w-full">Finish &amp; save signed copy</x-filament::button>
        </div>
    </div>
</x-filament-panels::page>
