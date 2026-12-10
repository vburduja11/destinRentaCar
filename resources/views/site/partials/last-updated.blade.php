{{-- Visible "Last updated": the newest change to the settings, fleet or places this page is built from. --}}
@props(['updated'])
<p class="mt-4 text-caption text-ink-muted">Last updated <time datetime="{{ $updated->toDateString() }}">{{ $updated->timezone('America/Chicago')->format('F j, Y') }}</time></p>
