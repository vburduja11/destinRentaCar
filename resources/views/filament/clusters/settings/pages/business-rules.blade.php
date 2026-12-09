@php
    use App\Domain\Settings\SettingStatus;
    use App\Domain\Settings\SettingType;
    $rule = $this->rule();
    $status = $this->status($rule->number);
    $total = count(\App\Domain\Settings\PolicyCatalog::rules());
    $tile = 'rounded-xl border bg-surface px-4 py-3 text-center transition-colors duration-quick ease-standard hover:border-gulf-deep focus-visible:outline-gulf-deep';
    $tileOn = 'border-2 border-gulf-deep bg-brand-soft text-gulf-deep';
    $tileOff = 'border-border text-ink';
@endphp

<x-filament-panels::page>
    {{-- Two columns only when there is room for both (container query), else the list sits on top. --}}
    <div class="@container">
    <div class="grid gap-5 @4xl:grid-cols-[330px_minmax(0,1fr)]">
        {{-- Rule list --}}
        <nav aria-label="Business rules" class="rounded-2xl border border-border bg-surface p-2.5 shadow-sm">
            <ol class="max-h-56 space-y-0.5 overflow-y-auto @4xl:max-h-[37rem]">
                @foreach (\App\Domain\Settings\PolicyCatalog::rules() as $item)
                    @php $itemStatus = $this->status($item->number); $active = $item->number === $rule->number; @endphp
                    <li>
                        <button type="button" wire:click="select({{ $item->number }})"
                            @if ($active) aria-current="step" @endif
                            @class([
                                'flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-body-m transition-colors duration-quick ease-standard',
                                'bg-brand-soft font-medium text-gulf-deep' => $active,
                                'text-ink hover:bg-subtle' => ! $active,
                            ])>
                            <span @class([
                                'grid size-7 shrink-0 place-items-center rounded-full text-caption font-medium',
                                'bg-ink text-white' => $active,
                                'bg-subtle text-ink-muted' => ! $active,
                            ])>{{ $item->number }}</span>
                            <span class="flex-1">{{ $item->title }}</span>
                            @if ($itemStatus === SettingStatus::Approved)
                                <svg class="size-4 text-success" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg>
                                <span class="sr-only">Approved</span>
                            @elseif (config('drc.approval_labels'))
                                <span class="size-2 rounded-full bg-policy-solid" aria-hidden="true"></span>
                                <span class="sr-only">{{ $itemStatus->label() }}</span>
                            @endif
                        </button>
                    </li>
                @endforeach
            </ol>
        </nav>

        {{-- One rule --}}
        <section aria-labelledby="rule-question" class="flex min-h-[36rem] flex-col rounded-2xl border border-border bg-surface p-7 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <p class="text-eyebrow font-semibold uppercase text-gulf-deep">Rule {{ $rule->number }} of {{ $total }} · {{ $rule->group->label() }}</p>
                @if ($status === SettingStatus::Approved)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-success-bg px-2.5 py-1 text-label-s font-medium text-success">Approved</span>
                @else
                    <x-policy-label :status="$status" />
                @endif
            </div>

            <h2 id="rule-question" class="mt-4 text-h2 font-semibold text-ink">{{ $rule->question }}</h2>
            <p class="mt-3 text-body-l text-ink-secondary">{{ $rule->help }}</p>

            <div class="mt-6 space-y-6">
                @foreach ($rule->fields as $i => $field)
                    <fieldset wire:key="field-{{ $rule->number }}-{{ $i }}">
                        <legend @class(['mb-2 text-label-m font-medium text-ink', 'sr-only' => count($rule->fields) === 1])>
                            {{ $field->label }}@unless ($field->required) <span class="font-normal text-ink-muted">(optional)</span>@endunless
                        </legend>

                        @switch($field->type)
                            @case(SettingType::Integer)
                            @case(SettingType::Duration)
                                @if ($field->presets)
                                    @php $isOther = filled($values[$i] ?? null) && ! in_array((string) $values[$i], array_map('strval', $field->presets), true); @endphp
                                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4" x-data="{ other: @js($isOther) }">
                                        @foreach ($field->presets as $preset)
                                            <button type="button" wire:click="choose({{ $i }}, {{ $preset }})" x-on:click="other = false"
                                                aria-pressed="{{ $this->isSelected($i, $preset) ? 'true' : 'false' }}"
                                                class="{{ $tile }} {{ $this->isSelected($i, $preset) ? $tileOn : $tileOff }}">
                                                <span class="block text-h3 font-semibold">{{ $preset }}</span>
                                                <span class="block text-caption text-ink-muted">{{ $field->unit }}</span>
                                            </button>
                                        @endforeach
                                        <div class="{{ $tile }} {{ $isOther ? $tileOn : $tileOff }}">
                                            <button type="button" data-testid="other-{{ $i }}" x-show="! other" x-on:click="other = true; $nextTick(() => $refs.other{{ $i }}.focus())" class="w-full">
                                                <span class="block text-h3 font-semibold">{{ $isOther ? $values[$i] : 'Other' }}</span>
                                                <span class="block text-caption text-ink-muted">{{ $isOther ? $field->unit : 'Type a number' }}</span>
                                            </button>
                                            <label x-show="other" x-cloak class="block">
                                                <span class="sr-only">Other {{ strtolower($field->label) }}</span>
                                                <input x-ref="other{{ $i }}" data-testid="other-input-{{ $i }}" type="number" inputmode="numeric" wire:model.blur="values.{{ $i }}"
                                                    class="w-full border-0 bg-transparent p-0 text-center text-h3 font-semibold focus:ring-0">
                                                <span class="block text-caption text-ink-muted">{{ $field->unit }}</span>
                                            </label>
                                        </div>
                                    </div>
                                @else
                                    <label class="flex max-w-xs items-center gap-2 rounded-xl border border-border bg-surface px-4 py-3 focus-within:border-gulf-deep">
                                        <span class="sr-only">{{ $field->label }}</span>
                                        <input type="number" inputmode="numeric" wire:model.blur="values.{{ $i }}" class="w-full border-0 bg-transparent p-0 text-body-l focus:ring-0">
                                        <span class="text-body-s text-ink-muted">{{ $field->unit }}</span>
                                    </label>
                                @endif
                                @break

                            @case(SettingType::Money)
                                <label class="flex max-w-xs items-center gap-2 rounded-xl border border-border bg-surface px-4 py-3 focus-within:border-gulf-deep">
                                    <span class="text-body-l text-ink-muted" aria-hidden="true">$</span>
                                    <span class="sr-only">{{ $field->label }} in dollars</span>
                                    <input type="text" inputmode="decimal" placeholder="0.00" wire:model.blur="values.{{ $i }}" class="w-full border-0 bg-transparent p-0 text-body-l focus:ring-0">
                                </label>
                                @break

                            @case(SettingType::Percent)
                                <label class="flex max-w-xs items-center gap-2 rounded-xl border border-border bg-surface px-4 py-3 focus-within:border-gulf-deep">
                                    <span class="sr-only">{{ $field->label }} in percent</span>
                                    <input type="text" inputmode="decimal" placeholder="0" wire:model.blur="values.{{ $i }}" class="w-full border-0 bg-transparent p-0 text-body-l focus:ring-0">
                                    <span class="text-body-l text-ink-muted" aria-hidden="true">%</span>
                                </label>
                                @break

                            @case(SettingType::Boolean)
                                <div class="grid max-w-md grid-cols-2 gap-3">
                                    @foreach ([true => 'Yes', false => 'No'] as $bool => $text)
                                        @php $on = ($values[$i] ?? null) === (bool) $bool; @endphp
                                        <button type="button" wire:click="choose({{ $i }}, {{ $bool ? 'true' : 'false' }})" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                            class="{{ $tile }} {{ $on ? $tileOn : $tileOff }} text-button-m font-semibold">{{ $text }}</button>
                                    @endforeach
                                </div>
                                @break

                            @case(SettingType::Choice)
                                <div class="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="{{ $field->label }}">
                                    @foreach ($field->options as $key => $text)
                                        @php $on = $this->isSelected($i, $key); @endphp
                                        <button type="button" role="radio" aria-checked="{{ $on ? 'true' : 'false' }}" wire:click="choose({{ $i }}, @js($key))"
                                            class="{{ $tile }} {{ $on ? $tileOn : $tileOff }} text-left text-body-m">{{ $text }}</button>
                                    @endforeach
                                </div>
                                @break

                            @case(SettingType::MultiChoice)
                                <div class="grid gap-3 sm:grid-cols-2">
                                    @foreach ($field->options as $key => $text)
                                        @php $on = $this->isSelected($i, $key); @endphp
                                        <button type="button" role="checkbox" aria-checked="{{ $on ? 'true' : 'false' }}" wire:click="toggleOption({{ $i }}, @js($key))"
                                            class="{{ $tile }} {{ $on ? $tileOn : $tileOff }} flex items-center gap-3 text-left text-body-m">
                                            <span @class(['grid size-5 place-items-center rounded-md border', 'border-gulf-deep bg-gulf-deep text-white' => $on, 'border-border-strong' => ! $on])>
                                                @if ($on)<svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg>@endif
                                            </span>
                                            {{ $text }}
                                        </button>
                                    @endforeach
                                </div>
                                @break

                            @case(SettingType::Text)
                                <label class="block">
                                    <span class="sr-only">{{ $field->label }}</span>
                                    <textarea rows="4" wire:model.blur="values.{{ $i }}" class="w-full rounded-xl border border-border bg-surface px-4 py-3 text-body-m focus:border-gulf-deep focus:ring-0"></textarea>
                                </label>
                                @break
                        @endswitch

                        @error("values.{$i}")
                            <p class="mt-2 text-body-s text-error" role="alert">{{ $message }}</p>
                        @enderror
                    </fieldset>
                @endforeach

                @error('values')
                    <p class="text-body-s text-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="mt-6 flex gap-3 rounded-xl bg-info-bg p-4 text-body-m text-info">
                <svg aria-hidden="true" class="mt-0.5 size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
                <p>What changes: {{ $this->whatChanges() }}</p>
            </div>

            @if ($line = $this->statusLine())
                <p class="mt-5 flex items-center gap-2 text-body-s text-ink-muted">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    {{ $line }}
                </p>
            @endif

            <div class="mt-auto flex flex-wrap items-center justify-between gap-3 pt-8">
                <button type="button" wire:click="previous" @disabled($rule->number === 1)
                    class="px-2 text-button-m font-semibold text-gulf-deep disabled:opacity-40">Back</button>
                <div class="flex flex-wrap gap-3">
                    <button type="button" wire:click="saveDraft" wire:loading.attr="disabled" data-testid="save-draft"
                        class="h-12 rounded-full border border-border-strong bg-surface px-6 text-button-m font-semibold text-ink transition duration-quick ease-standard hover:border-ink active:scale-[.98]">
                        Save draft
                    </button>
                    @if ($this->canApprove())
                        <button type="button" wire:click="approve" wire:loading.attr="disabled" data-testid="approve"
                            class="inline-flex h-12 items-center gap-2 rounded-full bg-ink px-6 text-button-m font-semibold text-white transition duration-quick ease-standard hover:bg-gulf-800 active:scale-[.98]">
                            Approve (Owner)
                            <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </button>
                    @endif
                </div>
            </div>
        </section>
    </div>
    </div>

    @if (config('drc.approval_labels'))
    <p class="mt-5 flex items-center gap-3 rounded-xl bg-policy-bg px-4 py-3.5 text-body-m text-policy">
        <svg aria-hidden="true" class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
        Live Stripe keys stay off while any rule needs approval. The Owner can override.
    </p>
    @endif
</x-filament-panels::page>
