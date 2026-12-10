{{-- "Back to booking DRC-…" (Figma 03, 05, 06). --}}
<a href="{{ route('manage.dashboard', $number) }}" wire:navigate class="inline-flex w-fit items-center gap-1.5 rounded-md text-label-s font-medium text-gulf-deep hover:underline"><x-site-chevron-left class="size-4" aria-hidden="true" />Back to booking {{ $number }}</a>
