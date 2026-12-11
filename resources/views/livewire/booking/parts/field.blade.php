{{--
  Text field with a leading icon (Figma input, 52 px). Errors fade in under it, no shake (D7).
  fix/input-validation: optional instant check on blur (resources/js/site/field-checks.js, same words as the server),
  as-you-type phone formatting (US by default; other countries start with +), inputmode/autocomplete for the right phone keyboard and autofill,
  a non-blocking warning, and one message area announced to screen readers (aria-describedby + aria-live).

  Options: model, label, type, icon, autocomplete, inputmode, placeholder, optional, wide, options (select),
           check (name|email|phone|license|zip|policy|date-from|date-until), from/until (+ message) for dates,
           min/max (date limits or license length), maxlength, warning, hint, blur (default true).
--}}
@php
    $id = 'f-'.str_replace('.', '-', $model);
    $type = $type ?? 'text';
    $check = $check ?? null;
    $blur = $blur ?? true;
    $wire = $blur ? 'wire:model.live.blur' : 'wire:model';
    $hasServerError = $errors->has($model);
    $describedBy = $id.'-msg'.(isset($hint) ? ' '.$id.'-hint' : '');
@endphp
<div class="flex flex-col gap-1.5 {{ $wide ?? false ? 'sm:col-span-2' : '' }}"
    @if ($check) x-data="fieldCheck(@js($check), { server: @js($hasServerError) })" @endif>
    <label for="{{ $id }}" class="text-label-s font-medium text-ink">{{ $label }}@if ($optional ?? false) <span class="text-ink-secondary">(optional)</span>@endif</label>
    <div class="relative">
            <x-dynamic-component :component="'site-'.($icon ?? 'user')" class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-gulf-deep" aria-hidden="true" />
            @if ($type === 'select')
                <select id="{{ $id }}" {{ $wire }}="{{ $model }}" @isset($autocomplete) autocomplete="{{ $autocomplete }}" @endisset
                    class="h-[52px] w-full appearance-none rounded-2xl border-[1.5px] bg-surface pl-12 pr-10 text-body-m text-ink focus:border-gulf @error($model) border-error @else border-border-strong @enderror"
                    aria-describedby="{{ $describedBy }}" @error($model) aria-invalid="true" @enderror>
                    <option value="">Choose…</option>
                    @foreach ($options as $o)<option>{{ $o }}</option>@endforeach
                </select>
                <x-site-chevron-right class="pointer-events-none absolute right-4 top-1/2 size-5 -translate-y-1/2 rotate-90 text-ink-secondary" aria-hidden="true" />
            @else
                <input id="{{ $id }}" type="{{ $type }}" {{ $wire }}="{{ $model }}"
                    @isset($autocomplete) autocomplete="{{ $autocomplete }}" @endisset
                    @isset($inputmode) inputmode="{{ $inputmode }}" @endisset
                    @isset($placeholder) placeholder="{{ $placeholder }}" @endisset
                    @isset($maxlength) maxlength="{{ $maxlength }}" @endisset
                    @if ($type === 'date' && isset($min)) min="{{ $min }}" @endif
                    @if ($type === 'date' && isset($max)) max="{{ $max }}" @endif
                    @if ($type === 'email' || $type === 'tel' || $check === 'license') autocapitalize="off" spellcheck="false" @endif
                    @isset($from) data-from="{{ $from }}" @endisset
                    @isset($until) data-until="{{ $until }}" @endisset
                    @isset($message) data-message="{{ $message }}" @endisset
                    @if ($check === 'license') data-min="{{ $min ?? 4 }}" data-max="{{ $max ?? 20 }}" @endif
                    @if ($check) @input="input($event)" @blur="blur($event)" :aria-invalid="invalid ? 'true' : null" @endif
                    aria-describedby="{{ $describedBy }}" @error($model) aria-invalid="true" @enderror
                    class="h-[52px] w-full rounded-2xl border-[1.5px] bg-surface pl-12 pr-4 text-body-m text-ink placeholder:text-ink-muted focus:border-gulf @error($model) border-error @else border-border-strong @enderror"
                    @if ($check) :class="error && '!border-error'" @endif>
            @endif
    </div>
    @isset($hint)<p id="{{ $id }}-hint" class="text-caption text-ink-secondary">{{ $hint }}</p>@endisset
    <div id="{{ $id }}-msg" aria-live="polite" class="flex flex-col gap-1 empty:hidden">
        @if ($check)
            <p class="drc-error text-label-s font-medium text-error" x-show="error" x-text="error" x-cloak></p>
            <p class="text-label-s font-medium text-ink" x-show="suggestion" x-cloak>Did you mean <button type="button" class="font-semibold text-gulf-deep underline underline-offset-2" @click="useSuggestion()" x-text="suggestion"></button>?</p>
        @endif
        @error($model)<p data-field-error class="drc-error text-label-s font-medium text-error" @if ($check) x-show="! error && server" @endif>{{ $message }}</p>@enderror
        @if (! empty($warning))<p class="text-label-s font-medium text-warning" data-field-warning>{{ $warning }}</p>@endif
    </div>
</div>
