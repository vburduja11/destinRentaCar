{{-- Text field with a leading icon (Figma input, 52 px). Errors fade in under it, no shake (D7). --}}
@php $id = 'f-'.str_replace('.', '-', $model); @endphp
<div class="flex flex-col gap-1.5 {{ $wide ?? false ? 'sm:col-span-2' : '' }}">
    <label for="{{ $id }}" class="text-label-s font-medium text-ink">{{ $label }}@if ($optional ?? false) <span class="text-ink-secondary">(optional)</span>@endif</label>
    <div class="relative">
        <x-dynamic-component :component="'site-'.($icon ?? 'user')" class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-gulf-deep" aria-hidden="true" />
        @if (($type ?? 'text') === 'select')
            <select id="{{ $id }}" wire:model="{{ $model }}" class="h-[52px] w-full appearance-none rounded-2xl border-[1.5px] bg-surface pl-12 pr-10 text-body-m text-ink focus:border-gulf @error($model) border-error @else border-border-strong @enderror" @error($model) aria-invalid="true" aria-describedby="{{ $id }}-err" @enderror>
                <option value="">Choose…</option>
                @foreach ($options as $o)<option>{{ $o }}</option>@endforeach
            </select>
            <x-site-chevron-right class="pointer-events-none absolute right-4 top-1/2 size-5 -translate-y-1/2 rotate-90 text-ink-secondary" aria-hidden="true" />
        @else
            <input id="{{ $id }}" type="{{ $type ?? 'text' }}" wire:model="{{ $model }}" @isset($autocomplete) autocomplete="{{ $autocomplete }}" @endisset @isset($placeholder) placeholder="{{ $placeholder }}" @endisset
                class="h-[52px] w-full rounded-2xl border-[1.5px] bg-surface pl-12 pr-4 text-body-m text-ink placeholder:text-ink-muted focus:border-gulf @error($model) border-error @else border-border-strong @enderror" @error($model) aria-invalid="true" aria-describedby="{{ $id }}-err" @enderror>
        @endif
    </div>
    @error($model)<p id="{{ $id }}-err" class="drc-error text-label-s font-medium text-error">{{ $message }}</p>@enderror
</div>
