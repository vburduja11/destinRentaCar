{{-- 403 · This road is closed. Figma "Website — Error pages". --}}
@include('errors.partials.page', [
    'code' => 403,
    'title' => 'Road closed',
    'heading' => 'This road is closed.',
    'body' => 'You do not have access to this page. If you work here, sign in with your staff account. Booked a car? Open it from Manage my booking.',
    'action' => 'Honk the horn',
    'hint' => 'Tap the car to honk',
    'primary' => ['Back home', route('home')],
    'secondary' => ['Manage my booking', route('booking.manage')],
])
