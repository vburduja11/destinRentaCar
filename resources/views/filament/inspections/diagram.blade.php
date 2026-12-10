{{-- The four sides of the car (Figma "Damage diagram" 412:5379) with numbered markers. $tappable: tap to mark. --}}
@php
    use App\Domain\Inspections\InspectionChecklist;
    $body = InspectionChecklist::diagramFor($vehicle?->body_type);
    $small = $small ?? false;
@endphp
<div @class(['grid items-end', 'grid-cols-[5fr_5fr] gap-x-6 gap-y-4' => ! $small, 'grid-cols-[5fr_5fr_3fr_3fr] gap-3' => $small])>
    @foreach (InspectionChecklist::SIDES as $side => $label)
        <figure @class(['flex flex-col items-center gap-1', 'px-[12%]' => ! $small && in_array($side, ['front', 'rear'], true)])>
            <div class="relative w-full"
                @if ($tappable ?? false)
                    role="button" tabindex="0" aria-label="Mark damage on the {{ strtolower($label) }}"
                    x-on:click="mark('{{ $side }}', $event)" x-on:keydown.enter.prevent="mark('{{ $side }}', null)" x-on:keydown.space.prevent="mark('{{ $side }}', null)"
                    class="cursor-crosshair rounded-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold"
                @endif>
                <div class="pointer-events-none [&>svg]:h-auto [&>svg]:w-full">{!! file_get_contents(resource_path("svg/damage/{$body}-{$side}.svg")) !!}</div>
                @foreach ($damages->where('side', $side) as $d)
                    <span @class([
                        'pointer-events-none absolute flex -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full font-semibold ring-2 ring-surface',
                        'size-6 text-caption' => ! $small, 'size-4 text-[9px]' => $small,
                        'bg-error text-white' => ($highlightNew ?? false) && $d->isNew(),
                        'bg-ink text-white' => ! (($highlightNew ?? false) && $d->isNew()),
                    ]) style="left: {{ $d->x }}%; top: {{ $d->y }}%" aria-hidden="true">{{ $d->number }}</span>
                @endforeach
                @if ($tappable ?? false)
                    <span x-show="pending && pending.side === '{{ $side }}'" x-cloak class="pointer-events-none absolute size-6 -translate-x-1/2 -translate-y-1/2 animate-pulse rounded-full border-2 border-dashed border-gulf-deep bg-brand-soft motion-reduce:animate-none" :style="pending ? `left:${pending.x}%;top:${pending.y}%` : ''" aria-hidden="true"></span>
                @endif
            </div>
            <figcaption @class(['font-medium uppercase tracking-[0.12em] text-ink-secondary', 'text-caption' => ! $small, 'text-[8px]' => $small])>{{ $label }}</figcaption>
        </figure>
    @endforeach
</div>
