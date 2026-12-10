{{-- 404 · We got stuck in the sand. Figma "Website — Error pages". --}}
@include('errors.partials.page', [
    'code' => 404,
    'title' => 'Page not found',
    'heading' => 'We got stuck in the sand.',
    'body' => 'That page is not here. It may have moved, or the link has a typo. Let us get you back on the road.',
    'action' => 'Push the car',
    'hint' => 'Tap the car to give it a push',
    'primary' => ['Back home', route('home')],
    'secondary' => ['Find a car', route('book')],
])
