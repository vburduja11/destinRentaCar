{{-- Figma A04 "New booking — price check & pay" (380:2199). --}}
@php
    use App\Filament\Pages\NewBooking;
    use App\Filament\Pages\Reservations;
    use App\Support\LocalTime;
    use App\Support\Money;
    $chosen = $this->chosen();
    $quote = $step === 5 ? $this->quote() : null;
    $card = 'drc-card p-5 lg:p-6';
    $field = 'h-12 w-full rounded-2xl border-[1.5px] border-border-strong bg-surface px-4 text-admin-body text-ink focus:border-gulf focus-visible:outline-2 focus-visible:outline-gold';
    $label = 'text-label-m font-medium text-ink';
    $err = 'text-label-s text-error';
    $summary = [
        1 => LocalTime::format(LocalTime::toUtc(str_replace('T', ' ', $pickupAt)), 'M j').' – '.LocalTime::format(LocalTime::toUtc(str_replace('T', ' ', $returnAt)), 'M j').' · '.(collect($this->places())->firstWhere('code', $pickupPlace)['title'] ?? ''),
        2 => $chosen?->displayName() ?? '',
        3 => $addons === [] ? 'None' : collect($this->extras())->whereIn('id', array_keys($addons))->map(fn ($a) => $a->name.' × '.$addons[$a->id])->join(', '),
        4 => $renter['name'],
        5 => 'Now',
    ];
@endphp
<x-filament-panels::page>
    <div class="grid grid-cols-[minmax(0,1fr)] items-start gap-5 lg:grid-cols-[240px_minmax(0,1fr)]">
        <nav class="drc-card p-4" aria-label="Steps">
            <ol class="flex flex-col gap-1">
                @foreach (NewBooking::STEPS as $n => $name)
                    @php($state = $n < $step ? 'done' : ($n === $step ? 'current' : 'todo'))
                    <li>
                        <button type="button" wire:click="goTo({{ $n }})" @disabled($n > $step) @if ($state === 'current') aria-current="step" @endif
                            @class(['flex w-full items-start gap-3 rounded-2xl px-3 py-3 text-left', 'bg-brand-soft' => $state === 'current', 'hover:bg-subtle' => $state === 'done', 'opacity-60' => $state === 'todo'])>
                            <span @class(['flex size-7 shrink-0 items-center justify-center rounded-full text-label-s font-semibold', 'bg-brand-soft text-gulf-deep' => $state === 'done', 'bg-ink text-white' => $state === 'current', 'bg-subtle text-ink-secondary' => $state === 'todo'])>
                                @if ($state === 'done')<x-filament::icon icon="drc-check" class="size-4" />@else{{ $n }}@endif
                            </span>
                            <span class="min-w-0">
                                <span @class(['block text-admin-body', 'font-medium text-gulf-deep' => $state === 'current', 'text-ink' => $state !== 'current'])>{{ $name }}</span>
                                @if ($state !== 'todo')<span @class(['block text-label-s', 'text-gulf-deep' => $state === 'current', 'text-ink-secondary' => $state !== 'current'])>{{ $summary[$n] }}</span>@endif
                            </span>
                        </button>
                    </li>
                @endforeach
            </ol>
        </nav>

        <div class="flex flex-col gap-5">
            <section class="{{ $card }}" aria-labelledby="src">
                <h2 id="src" class="text-h4 font-semibold text-ink">How did this booking come in?</h2>
                <div class="mt-3 flex gap-2" role="radiogroup" aria-labelledby="src">
                    @foreach (['phone' => 'Phone', 'walk_in' => 'Walk-in'] as $key => $name)
                        <button type="button" role="radio" aria-checked="{{ $source === $key ? 'true' : 'false' }}" wire:click="$set('source', '{{ $key }}')"
                            @class(['inline-flex h-12 items-center gap-2 rounded-full border-[1.5px] px-5 text-label-l font-medium', 'border-gulf-deep bg-brand-soft text-gulf-deep' => $source === $key, 'border-border text-ink hover:bg-subtle' => $source !== $key])>{{ $name }}</button>
                    @endforeach
                </div>
            </section>

            @switch($step)
                @case(1)
                    <section class="{{ $card }} flex flex-col gap-4" aria-labelledby="s1">
                        <h2 id="s1" class="text-h4 font-semibold text-ink">Dates & places</h2>
                        <div class="grid gap-4 md:grid-cols-2">
                            <div class="flex flex-col gap-1.5"><label for="nb-pick" class="{{ $label }}">Pickup (Central Time)</label><input id="nb-pick" type="datetime-local" wire:model="pickupAt" class="{{ $field }}">@error('pickupAt')<p class="{{ $err }}" role="alert">{{ $message }}</p>@enderror</div>
                            <div class="flex flex-col gap-1.5"><label for="nb-ret" class="{{ $label }}">Return (Central Time)</label><input id="nb-ret" type="datetime-local" wire:model="returnAt" class="{{ $field }}">@error('returnAt')<p class="{{ $err }}" role="alert">{{ $message }}</p>@enderror</div>
                            <div class="flex flex-col gap-1.5"><label for="nb-pp" class="{{ $label }}">Pickup place</label>
                                <select id="nb-pp" wire:model.live="pickupPlace" class="{{ $field }}">@foreach ($this->places() as $p)<option value="{{ $p['code'] }}">{{ $p['title'] }}</option>@endforeach</select>
                                @error('pickupPlace')<p class="{{ $err }}" role="alert">{{ $message }}</p>@enderror</div>
                            <div class="flex flex-col gap-1.5"><label for="nb-rp" class="{{ $label }}">Return place</label>
                                <select id="nb-rp" wire:model.live="returnPlace" class="{{ $field }}">@foreach ($this->places() as $p)<option value="{{ $p['code'] }}">{{ $p['title'] }}</option>@endforeach</select></div>
                            @if ($pickupPlace === 'custom' || $returnPlace === 'custom')
                                <div class="flex flex-col gap-1.5"><label for="nb-addr" class="{{ $label }}">Delivery address</label><input id="nb-addr" type="text" wire:model="address" class="{{ $field }}" autocomplete="street-address"></div>
                                <div class="flex flex-col gap-1.5"><label for="nb-zip" class="{{ $label }}">ZIP</label><input id="nb-zip" type="text" inputmode="numeric" maxlength="5" wire:model="zip" class="{{ $field }}">@error('zip')<p class="{{ $err }}" role="alert">{{ $message }}</p>@enderror</div>
                            @endif
                        </div>
                    </section>
                    @break
                @case(2)
                    <section class="{{ $card }}" aria-labelledby="s2">
                        <h2 id="s2" class="text-h4 font-semibold text-ink">Car</h2>
                        @error('classId')<p class="{{ $err }} mt-2" role="alert">{{ $message }}</p>@enderror
                        <div class="mt-3 grid gap-3 md:grid-cols-2" role="radiogroup" aria-labelledby="s2">
                            @foreach ($this->classes() as $row)
                                @php($c = $row['class'])
                                <button type="button" role="radio" aria-checked="{{ $classId === $c->id ? 'true' : 'false' }}" wire:click="$set('classId', {{ $c->id }})" @disabled($row['free'] < 1)
                                    @class(['flex w-full items-center justify-between gap-3 rounded-2xl border-[1.5px] px-4 py-3.5 text-left disabled:opacity-50', 'border-gulf-deep bg-brand-soft' => $classId === $c->id, 'border-border hover:bg-subtle' => $classId !== $c->id])>
                                    <span><span class="block text-admin-body font-medium text-ink">{{ $c->displayName() }}</span><span class="block text-label-s text-ink-secondary">{{ $row['free'] > 0 ? $row['free'].' free' : 'None free for these dates' }}</span></span>
                                    <span class="text-admin-body tabular-nums text-ink">{{ Money::format((int) $c->daily_rate_cents) }}/day</span>
                                </button>
                            @endforeach
                        </div>
                    </section>
                    @break
                @case(3)
                    <section class="{{ $card }}" aria-labelledby="s3">
                        <h2 id="s3" class="text-h4 font-semibold text-ink">Extras</h2>
                        <ul class="mt-2">
                            @forelse ($this->extras() as $a)
                                @php($q = $addons[$a->id] ?? 0)
                                <li class="flex items-center gap-3 border-b border-border py-3 last:border-0">
                                    <span class="flex-1 text-admin-body text-ink">{{ $a->name }}</span>
                                    <span class="text-label-s tabular-nums text-ink-secondary">{{ $a->priceLine() ?? 'Price to be confirmed' }}</span>
                                    <button type="button" class="drc-icon-btn" wire:click="setQty({{ $a->id }}, {{ $q - 1 }})" @disabled($q === 0) aria-label="One less {{ $a->name }}">−</button>
                                    <span class="w-6 text-center tabular-nums" aria-live="polite">{{ $q }}</span>
                                    <button type="button" class="drc-icon-btn" wire:click="setQty({{ $a->id }}, {{ $q + 1 }})" aria-label="One more {{ $a->name }}">+</button>
                                </li>
                            @empty
                                <li class="py-3 text-admin-body text-ink-secondary">No extras are offered. Add them on the Extras page.</li>
                            @endforelse
                        </ul>
                    </section>
                    @break
                @case(4)
                    <section class="{{ $card }} flex flex-col gap-4" aria-labelledby="s4">
                        <h2 id="s4" class="text-h4 font-semibold text-ink">Drivers</h2>
                        <p class="text-label-m text-ink-secondary">The renter. They send their license and insurance card from the booking link; staff check them by hand.</p>
                        <div class="grid gap-4 md:grid-cols-3">
                            <div class="flex flex-col gap-1.5"><label for="nb-name" class="{{ $label }}">Full name</label><input id="nb-name" type="text" wire:model="renter.name" class="{{ $field }}" autocomplete="off">@error('renter.name')<p class="{{ $err }}" role="alert">{{ $message }}</p>@enderror</div>
                            <div class="flex flex-col gap-1.5"><label for="nb-email" class="{{ $label }}">Email</label><input id="nb-email" type="email" wire:model="renter.email" class="{{ $field }}" autocomplete="off">@error('renter.email')<p class="{{ $err }}" role="alert">{{ $message }}</p>@enderror</div>
                            <div class="flex flex-col gap-1.5"><label for="nb-phone" class="{{ $label }}">Phone</label><input id="nb-phone" type="tel" wire:model="renter.phone" class="{{ $field }}" autocomplete="off">@error('renter.phone')<p class="{{ $err }}" role="alert">{{ $message }}</p>@enderror</div>
                        </div>
                    </section>
                    @break
                @case(5)
                    <section class="{{ $card }}" aria-labelledby="s5">
                        <div class="flex items-center justify-between"><h2 id="s5" class="text-h4 font-semibold text-ink">Price check</h2><span class="text-label-s text-ink-secondary">Same rules as online</span></div>
                        @if ($quote)
                            <dl class="mt-2">
                                @foreach ($quote->lines as $line)
                                    <div class="flex justify-between gap-3 border-b border-border py-3 text-admin-body"><dt class="text-ink-secondary">{{ $line->label }}{{ $line->quantity > 1 ? ' × '.$line->quantity : '' }}</dt><dd class="tabular-nums text-ink">{{ $line->amountCents === 0 ? 'Free' : Money::format($line->amountCents) }}</dd></div>
                                @endforeach
                                <div class="flex justify-between gap-3 border-b border-border py-3 text-admin-body"><dt class="text-ink-secondary">Taxes and surcharges</dt><dd class="tabular-nums text-ink">{{ Money::format($quote->taxCents) }}</dd></div>
                                <div class="flex justify-between gap-3 pt-4"><dt class="text-h4 font-semibold text-ink">Rental total</dt><dd class="text-h3 font-semibold tabular-nums text-ink">{{ Money::format($quote->totalCents) }}</dd></div>
                            </dl>
                            @unless ($quote->isComplete())
                                <p class="mt-3 rounded-2xl bg-warning-bg px-4 py-3 text-label-m text-ink" role="alert">Not priced yet: {{ implode(', ', $quote->missing) }}. Set it in Settings, then come back.</p>
                            @endunless
                        @endif
                    </section>
                    <section class="{{ $card }}" aria-labelledby="pay-h">
                        <h2 id="pay-h" class="text-h4 font-semibold text-ink">How will they pay?</h2>
                        <div class="mt-3 grid gap-3 md:grid-cols-2" role="radiogroup" aria-labelledby="pay-h">
                            <button type="button" role="radio" aria-checked="{{ $payBy === 'ipad' ? 'true' : 'false' }}" wire:click="$set('payBy', 'ipad')"
                                @class(['flex flex-col items-start gap-3 rounded-[20px] border-[1.5px] p-5 text-left', 'border-gulf-deep bg-brand-soft' => $payBy === 'ipad', 'border-border hover:bg-subtle' => $payBy !== 'ipad'])>
                                <span class="flex size-10 items-center justify-center rounded-xl bg-ink text-white"><x-filament::icon icon="drc-payments" class="size-5" /></span>
                                <span><span class="block text-admin-body font-medium text-ink">Pay on this iPad</span><span class="block text-label-s text-ink-secondary">Card goes into the Stripe form here</span></span>
                            </button>
                            <button type="button" role="radio" aria-checked="{{ $payBy === 'link' ? 'true' : 'false' }}" wire:click="$set('payBy', 'link')"
                                @class(['flex flex-col items-start gap-3 rounded-[20px] border-[1.5px] p-5 text-left', 'border-gulf-deep bg-brand-soft' => $payBy === 'link', 'border-border hover:bg-subtle' => $payBy !== 'link'])>
                                <span class="flex size-10 items-center justify-center rounded-xl bg-subtle text-ink"><x-filament::icon icon="drc-agreements" class="size-5" /></span>
                                <span><span class="block text-admin-body font-medium text-ink">Send pay link</span><span class="block text-label-s text-ink-secondary">Email link to {{ $renter['email'] }}</span></span>
                            </button>
                        </div>
                        @error('book')<p class="{{ $err }} mt-3" role="alert">{{ $message }}</p>@enderror
                        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                            <p class="text-label-s text-ink-secondary">No SMS at launch: links go by email. The car is kept as "Awaiting payment" until paid.</p>
                            <x-filament::button size="xl" wire:click="book" :disabled="! $quote?->isComplete()" icon="drc-arrow-right" icon-position="after">
                                {{ $payBy === 'ipad' ? 'Continue to payment' : 'Book and send link' }} · {{ $quote ? Money::format($quote->totalCents) : '' }}
                            </x-filament::button>
                        </div>
                    </section>
                    @break
            @endswitch

            @if ($step < 5)
                <div class="flex justify-between">
                    <a href="{{ Reservations::getUrl() }}" class="inline-flex h-12 items-center text-label-l font-semibold text-gulf-deep hover:underline">Cancel</a>
                    <x-filament::button size="xl" wire:click="next" icon="drc-arrow-right" icon-position="after">Continue</x-filament::button>
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
