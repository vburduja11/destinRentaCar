{{-- 500 · Engine trouble on our side. Figma "Website — Error pages". --}}
@include('errors.partials.page', [
    'code' => 500,
    'title' => 'Something went wrong',
    'heading' => 'Engine trouble on our side.',
    'body' => 'Something broke while loading this page. It is not you. Please try again in a minute, or call us and we will sort it out.',
    'action' => 'Tighten things up with the wrench',
    'hint' => 'Tap the wrench to tighten things up',
    'primary' => ['Try again', url()->full()],
    'secondary' => ['Back home', route('home')],
])
