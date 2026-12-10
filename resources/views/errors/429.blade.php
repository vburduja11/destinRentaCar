{{-- 429 · Bit of a traffic jam. Figma "Website — Error pages". --}}
@php($retryAfter = max(1, (int) (isset($exception) && method_exists($exception, 'getHeaders') ? ($exception->getHeaders()['Retry-After'] ?? 30) : 30)))
@include('errors.partials.page', [
    'code' => 429,
    'title' => 'Too many tries',
    'heading' => 'Bit of a traffic jam.',
    'body' => 'Too many tries in a short time. Wait a moment: when the light turns green you can try again.',
    'action' => 'Watch the traffic light',
    'hint' => 'Green light in '.intdiv($retryAfter, 60).':'.str_pad((string) ($retryAfter % 60), 2, '0', STR_PAD_LEFT),
    'primary' => ['Try again', url()->full()],
    'secondary' => ['call'],
    'retryAfter' => $retryAfter,
])
