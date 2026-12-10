<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $title ?? 'Destin Rent A Car · Car rental in Miramar Beach and Destin, FL' }}</title>
    <meta name="description" content="{{ $description ?? 'Beach-ready cars in Miramar Beach and Destin, Florida. Free pickup at our office or contactless airport delivery.' }}">
    <meta name="theme-color" content="#f6fbfa">
    <link rel="canonical" href="{{ $canonical ?? url()->current() }}">
    <link rel="preload" href="{{ Vite::asset('resources/fonts/geist/Geist-Variable.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    {{ $head ?? '' }}
</head>
<body x-data class="min-h-dvh bg-bg font-sans text-body-m text-ink antialiased">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:rounded-full focus:bg-ink focus:px-5 focus:py-3 focus:text-label-m focus:text-white">Skip to content</a>
    {{ $slot }}
    @livewireScriptConfig
</body>
</html>
