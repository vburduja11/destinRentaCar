{{-- A list of fact sentences; empty (not set yet) ones are skipped. --}}
@props(['items'])
@php $items = array_values(array_filter($items)); @endphp
@if ($items !== [])
    <ul class="flex flex-col gap-2.5">
        @foreach ($items as $item)
            <li class="flex gap-3"><x-site-check class="mt-1 size-5 shrink-0 text-gulf-deep" aria-hidden="true" /><span>{{ $item }}</span></li>
        @endforeach
    </ul>
@endif
