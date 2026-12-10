{{-- Figma 334:897 "01 Find my booking", states 334:996. --}}
@php
    use App\Domain\Manage\ManageAccess;
    $card = 'flex flex-col gap-4 rounded-[28px] bg-surface p-6 shadow-md';
    $pill = 'w-fit rounded-full bg-subtle px-3 py-1 text-caption font-medium text-ink-secondary';
@endphp
<div class="mx-auto grid max-w-[1120px] grid-cols-[minmax(0,1fr)] gap-10 lg:grid-cols-[1fr_440px] lg:items-center lg:gap-16 lg:py-10">
    <div class="drc-step-in flex flex-col gap-4">
        <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">My booking</p>
        <h1 class="text-[40px] font-semibold leading-[44px] tracking-[-0.03em] text-ink lg:text-[64px] lg:leading-[68px]">Find your booking</h1>
        <p class="max-w-[520px] text-body-l text-ink-secondary">No account needed. Enter your booking number and the email you booked with, and we will email you a secure link.</p>
        <ul class="mt-2 hidden flex-col gap-3 sm:flex">
            @foreach (['calendar' => 'Change dates or extend your trip', 'card' => 'See your trip, receipts and deposit hold', 'user' => 'Add a driver or upload a license photo', 'sign' => 'Sign your agreement online'] as $icon => $text)
                <li class="flex items-center gap-3 text-body-m text-ink"><span class="flex size-9 items-center justify-center rounded-full bg-brand-soft text-gulf-deep"><x-dynamic-component :component="'site-'.$icon" class="size-4" aria-hidden="true" /></span>{{ $text }}</li>
            @endforeach
        </ul>
    </div>

    <div aria-live="polite">
        @if ($state === 'sent')
            <section class="{{ $card }} drc-step-in" aria-labelledby="find-sent">
                <span class="{{ $pill }}">Link sent</span>
                <span class="flex size-12 items-center justify-center rounded-full bg-brand-soft text-gulf-deep"><x-site-message class="size-5" aria-hidden="true" /></span>
                <h2 id="find-sent" class="text-h3 font-semibold text-ink">Check your email</h2>
                <p class="text-body-m text-ink-secondary">If {{ $number }} matches {{ $sentTo }}, a secure link is on its way. It works for {{ ManageAccess::LINK_MINUTES }} minutes.</p>
                <div x-data="{ left: 45, init() { const t = setInterval(() => { if (--this.left <= 0) clearInterval(t) }, 1000) } }" class="pt-1 text-center">
                    <p x-show="left > 0" class="text-label-m font-semibold text-gulf-deep">Resend in <span x-text="'0:' + String(left).padStart(2, '0')">0:45</span></p>
                    <button type="button" x-show="left <= 0" x-cloak wire:click="sendLink" class="text-label-m font-semibold text-gulf-deep underline underline-offset-4">Resend the link</button>
                </div>
                <button type="button" wire:click="startOver" class="text-label-s font-medium text-ink-secondary underline underline-offset-4">Use another booking</button>
            </section>
        @elseif ($state === 'code')
            <section class="{{ $card }} drc-step-in" aria-labelledby="find-code">
                <span class="{{ $pill }}">Enter code</span>
                <h2 id="find-code" class="text-h3 font-semibold text-ink">Enter the 6-digit code</h2>
                <p class="text-body-s text-ink-secondary">We sent it to {{ ManageAccess::maskEmail($sentTo) }}. It works for {{ ManageAccess::CODE_MINUTES }} minutes.</p>
                <form wire:submit="verify" class="flex flex-col gap-4">
                    <div x-data="{ d: ['', '', '', '', '', ''],
                            put(i, v) { v = v.replace(/\D/g, ''); if (v.length > 1) { this.fill(v); return } this.d[i] = v; if (v && i < 5) this.$refs['c' + (i + 1)].focus(); this.$wire.code = this.d.join('') },
                            fill(v) { v.replace(/\D/g, '').slice(0, 6).split('').forEach((c, i) => this.d[i] = c); this.$wire.code = this.d.join(''); this.$refs['c' + Math.min(5, v.length)]?.focus() },
                            back(i) { if (! this.d[i] && i > 0) this.$refs['c' + (i - 1)].focus() } }"
                        class="flex gap-2" role="group" aria-label="6-digit code">
                        @for ($i = 0; $i < 6; $i++)
                            <input x-ref="c{{ $i }}" type="text" inputmode="numeric" autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}" maxlength="6" aria-label="Digit {{ $i + 1 }}"
                                :value="d[{{ $i }}]" @input="put({{ $i }}, $event.target.value)" @keydown.backspace="back({{ $i }})" @paste.prevent="fill($event.clipboardData.getData('text'))"
                                @if ($i === 0) autofocus @endif
                                class="h-14 w-full min-w-0 rounded-2xl border-[1.5px] bg-surface text-center text-h3 font-semibold text-ink focus:border-gulf @error('code') border-error @else border-border-strong @enderror">
                        @endfor
                    </div>
                    @error('code')<p class="drc-error text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
                    <x-site::button type="submit" :icon="null" class="w-full">Open my booking</x-site::button>
                </form>
                <div class="flex justify-between text-label-s font-medium">
                    <button type="button" wire:click="sendCode" class="text-gulf-deep underline underline-offset-4">Send a new code</button>
                    <button type="button" wire:click="startOver" class="text-ink-secondary underline underline-offset-4">Use another booking</button>
                </div>
            </section>
        @else
            <section class="{{ $card }} drc-step-in" aria-labelledby="find-form">
                <h2 id="find-form" class="text-h3 font-semibold text-ink">Booking details</h2>
                @if ($state === 'too_many')
                    <div class="flex gap-3 rounded-2xl bg-warning-bg px-4 py-3.5" role="alert">
                        <x-site-clock class="mt-0.5 size-5 shrink-0 text-warning" aria-hidden="true" />
                        <p class="text-body-s text-ink"><span class="block font-medium text-warning">Too many tries</span>For your security, please wait {{ ManageAccess::CODE_MINUTES }} minutes and try again{{ $business->phone() ? ', or call '.$business->phone() : '' }}.</p>
                    </div>
                @elseif ($state === 'not_found')
                    <div class="flex gap-3 rounded-2xl bg-error-bg px-4 py-3.5" role="alert">
                        <x-site-info class="mt-0.5 size-5 shrink-0 text-error" aria-hidden="true" />
                        <p class="text-body-s text-ink"><span class="block font-medium text-error">We could not find that booking</span>Check the booking number in your confirmation email. It starts with DRC.</p>
                    </div>
                @elseif ($state === 'expired')
                    <div class="flex gap-3 rounded-2xl bg-info-bg px-4 py-3.5" role="status">
                        <x-site-lock class="mt-0.5 size-5 shrink-0 text-info" aria-hidden="true" />
                        <p class="text-body-s text-ink"><span class="block font-medium text-info">Open your booking again</span>For your security, we ask again after a few hours. We will email you a new link.</p>
                    </div>
                @endif
                <form wire:submit="sendLink" class="relative flex flex-col gap-4">
                    {{-- Honeypot (Notion I8): people never see or fill it. --}}
                    <div class="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true"><label>Leave this empty<input type="text" wire:model="website" tabindex="-1" autocomplete="off"></label></div>
                    @include('livewire.booking.parts.field', ['model' => 'number', 'label' => 'Booking number', 'icon' => 'receipt', 'placeholder' => 'DRC-', 'autocomplete' => 'off'])
                    @include('livewire.booking.parts.field', ['model' => 'email', 'label' => 'Email you booked with', 'type' => 'email', 'icon' => 'message', 'autocomplete' => 'email'])
                    <x-site::button type="submit" class="w-full" wire:loading.attr="disabled">Email me a secure link</x-site::button>
                </form>
                <div class="flex items-center gap-3 text-caption text-ink-secondary" aria-hidden="true"><span class="h-px flex-1 bg-border"></span>or<span class="h-px flex-1 bg-border"></span></div>
                <button type="button" wire:click="sendCode" class="drc-press h-12 rounded-full border-[1.5px] border-border-strong text-button-m font-semibold text-ink hover:bg-subtle">Send me a 6-digit code instead</button>
                @if ($business->phone())
                    <p class="text-caption text-ink-secondary">Lost your booking number? Call or text <a href="tel:{{ $business->phoneE164() }}" class="font-medium text-ink underline underline-offset-2">{{ $business->phone() }}</a>.</p>
                @endif
            </section>
        @endif
    </div>
</div>
