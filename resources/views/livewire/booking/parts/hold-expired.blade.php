{{-- Checkout hold expired (Figma 312:1254). --}}
<div class="drc-error mx-auto mt-6 flex max-w-[560px] flex-col gap-4 rounded-[28px] bg-surface p-7 shadow-md" role="alert">
    <span class="flex size-12 items-center justify-center rounded-full bg-warning-bg text-warning"><x-site-clock class="size-6" aria-hidden="true" /></span>
    <h1 class="text-h3 font-semibold text-ink">Your {{ (int) (app(\App\Domain\Settings\Policy::class)->get('booking.hold_minutes') ?? 15) }}-minute hold ended</h1>
    <p class="text-body-m text-ink-secondary">We held this car and price for you. Check that it is still free to carry on. Your details are saved.</p>
    <div class="flex items-center gap-5">
        <x-site::button type="button" wire:click="recheck" :icon="''">Check again</x-site::button>
        <a href="{{ route('book') }}" class="text-button-m font-semibold text-gulf-deep">Start over</a>
    </div>
</div>
