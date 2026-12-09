<div class="flex items-center gap-2 px-5">
    <h2 @isset($id) id="{{ $id }}" @endisset class="flex-1 text-h3 font-semibold text-ink">{{ $title }}</h2>
    @isset($link)
        <a href="{{ $href }}" class="flex items-center gap-0.5 rounded-md py-1.5 pl-2 text-label-s font-medium text-gulf-deep">{{ $link }}<x-site-chevron-right class="size-4" aria-hidden="true" /></a>
    @endisset
</div>
