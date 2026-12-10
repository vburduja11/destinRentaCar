{{-- Settings › Needs approval: the owner's answers in one list (docs/OWNER-QUESTIONS.md). --}}
@php
    use App\Domain\Settings\SettingStatus;
    use App\Domain\Settings\SettingType;
    use App\Filament\Clusters\Settings\Pages\NeedsApproval;
    $rows = $this->rows();
    $canApprove = $this->canApprove();
    $input = 'w-full rounded-xl border border-border bg-surface px-3.5 py-2.5 text-body-m text-ink focus:border-gulf-deep focus:ring-0';
@endphp
<x-filament-panels::page>
    <div class="flex flex-col gap-5">
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-border bg-surface px-5 py-4 shadow-sm">
            <p class="text-body-m text-ink-secondary">
                <span class="font-semibold text-ink">{{ $this->pendingCount() }}</span> {{ \Illuminate\Support\Str::plural('value', $this->pendingCount()) }} still need the owner's answer.
                {{ $canApprove ? 'Edit a value if needed, then switch on Approve.' : 'Edit a value and the Owner approves it.' }}
            </p>
            <label class="inline-flex cursor-pointer items-center gap-2.5 text-label-m font-medium text-ink">
                <input type="checkbox" wire:model.live="onlyPending" class="size-5 rounded border-border-strong text-gulf-deep focus:ring-gulf-deep" />
                Needs client approval
            </label>
        </div>

        @if ($rows === [])
            <p class="rounded-2xl border border-border bg-surface p-8 text-center text-body-m text-ink-secondary shadow-sm">Every value is approved.</p>
        @else
            <ul class="flex flex-col overflow-hidden rounded-2xl border border-border bg-surface shadow-sm" role="list">
                @foreach ($rows as ['field' => $field, 'where' => $where, 'status' => $status])
                    @php $dk = NeedsApproval::draftKey($field->key); $approved = $status === SettingStatus::Approved; @endphp
                    <li wire:key="setting-{{ $dk }}" class="grid gap-3 border-b border-border px-5 py-4 last:border-0 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)_auto] lg:items-center lg:gap-6">
                        <div class="flex min-w-0 flex-col gap-0.5">
                            <p class="text-caption font-medium uppercase tracking-[0.08em] text-gulf-deep">{{ $where }}</p>
                            <p class="text-label-m font-semibold text-ink">{{ $field->label }}@if ($field->unit) <span class="font-normal text-ink-muted">({{ $field->unit }})</span>@endif</p>
                            @if ($field->help)<p class="text-caption text-ink-secondary">{{ $field->help }}</p>@endif
                        </div>

                        <form wire:submit="save('{{ $field->key }}')" class="flex flex-col gap-1.5">
                            <div class="flex items-start gap-2">
                                <div class="min-w-0 flex-1">
                                    @switch($field->type)
                                        @case(SettingType::Money)
                                            <div class="flex items-center gap-1.5 rounded-xl border border-border bg-surface px-3.5 focus-within:border-gulf-deep"><span class="text-ink-muted">$</span><input type="text" inputmode="decimal" wire:model="drafts.{{ $dk }}" aria-label="{{ $field->label }} in dollars" class="w-full border-0 bg-transparent py-2.5 text-body-m focus:ring-0" /></div>
                                            @break
                                        @case(SettingType::Percent)
                                            <div class="flex items-center gap-1.5 rounded-xl border border-border bg-surface px-3.5 focus-within:border-gulf-deep"><input type="text" inputmode="decimal" wire:model="drafts.{{ $dk }}" aria-label="{{ $field->label }} in percent" class="w-full border-0 bg-transparent py-2.5 text-body-m focus:ring-0" /><span class="text-ink-muted">%</span></div>
                                            @break
                                        @case(SettingType::Integer)
                                        @case(SettingType::Duration)
                                            <input type="text" inputmode="numeric" wire:model="drafts.{{ $dk }}" aria-label="{{ $field->label }}" class="{{ $input }}" />
                                            @break
                                        @case(SettingType::Boolean)
                                            <select wire:model="drafts.{{ $dk }}" aria-label="{{ $field->label }}" class="{{ $input }}"><option value="">Not set</option><option value="1">Yes</option><option value="0">No</option></select>
                                            @break
                                        @case(SettingType::Choice)
                                            <select wire:model="drafts.{{ $dk }}" aria-label="{{ $field->label }}" class="{{ $input }}"><option value="">Not set</option>@foreach ($field->options as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
                                            @break
                                        @case(SettingType::MultiChoice)
                                            <fieldset class="flex flex-wrap gap-x-4 gap-y-1.5"><legend class="sr-only">{{ $field->label }}</legend>
                                                @foreach ($field->options as $value => $label)
                                                    <label class="inline-flex items-center gap-1.5 text-body-s text-ink"><input type="checkbox" value="{{ $value }}" wire:model="drafts.{{ $dk }}" class="rounded border-border-strong text-gulf-deep focus:ring-gulf-deep" />{{ $label }}</label>
                                                @endforeach
                                            </fieldset>
                                            @break
                                        @default
                                            <textarea rows="2" wire:model="drafts.{{ $dk }}" aria-label="{{ $field->label }}" class="{{ $input }}"></textarea>
                                    @endswitch
                                </div>
                                <button type="submit" wire:loading.attr="disabled" class="h-11 shrink-0 rounded-full border border-border-strong bg-surface px-4 text-button-m font-semibold text-ink transition duration-quick ease-standard hover:border-ink active:scale-[.98]">Save</button>
                            </div>
                            @error($field->key)<p class="text-caption text-error" role="alert">{{ $message }}</p>@enderror
                        </form>

                        <div class="flex items-center gap-3 lg:justify-end">
                            @if ($canApprove)
                                <button type="button" role="switch" aria-checked="{{ $approved ? 'true' : 'false' }}" wire:click="toggleApproval('{{ $field->key }}')" class="group inline-flex items-center gap-2.5 text-label-m font-medium text-ink">
                                    <span @class(['relative h-6 w-11 rounded-full transition-colors duration-quick ease-standard', 'bg-success' => $approved, 'bg-border-strong' => ! $approved])>
                                        <span @class(['absolute top-0.5 size-5 rounded-full bg-white shadow transition-all duration-quick ease-standard', 'left-[22px]' => $approved, 'left-0.5' => ! $approved])></span>
                                    </span>
                                    Approve<span class="sr-only"> {{ $field->label }}</span>
                                </button>
                            @else
                                <span @class(['rounded-full px-2.5 py-1 text-label-s font-medium', 'bg-success-bg text-success' => $approved, 'bg-subtle text-ink-secondary' => ! $approved])>{{ $approved ? 'Approved' : 'Waiting for the Owner' }}</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-filament-panels::page>
