{{-- 503 · Quick pit stop. Figma "Website — Error pages". --}}
@include('errors.partials.page', [
    'code' => 503,
    'title' => 'Back soon',
    'heading' => 'Quick pit stop.',
    'body' => 'We are tuning up the site and will be back in a few minutes. Your bookings are safe.',
    'action' => 'Raise the lift',
    'hint' => 'Tap the car to raise the lift',
    'primary' => ['Try again', url()->full()],
    'secondary' => ['call'],
])
