{{-- 419 · The meter ran out. Figma "Website — Error pages". --}}
@include('errors.partials.page', [
    'code' => 419,
    'title' => 'Page expired',
    'heading' => 'The meter ran out.',
    'body' => 'This page was open for a long time, so it expired to keep your details safe. Refresh the page and try again.',
    'action' => 'Add a coin to the meter',
    'hint' => 'Tap the meter to add a coin',
    'primary' => ['Refresh the page', url()->previous() ?: route('home')],
    'secondary' => ['Back home', route('home')],
])
