{{-- 1200×630 share card for one public page; scripts/share-images.mjs screenshots it to public/images/og/{key}.jpg. Local only. --}}
<!DOCTYPE html>
<html lang="en-US">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="m-0 bg-gulf-800 font-sans antialiased">
    <div class="relative flex h-[630px] w-[1200px] overflow-hidden bg-gulf-800">
        <div class="pointer-events-none absolute -right-40 -top-40 size-[640px] rounded-full bg-[radial-gradient(closest-side,#00d1a855,#00d1a800)]"></div>
        <div class="relative z-10 flex w-[640px] flex-col justify-between p-16">
            <div class="flex items-center gap-3">
                <img src="{{ asset('images/logo-mark.svg') }}" alt="" width="52" height="52" class="size-[52px]">
                <span class="text-[26px] font-semibold tracking-[-0.02em] text-white">{{ $brand }}</span>
            </div>
            <div class="flex flex-col gap-5">
                <p class="text-[20px] font-semibold uppercase tracking-[0.14em] text-gulf">{{ $eyebrow }}</p>
                <h1 class="text-[56px] font-semibold leading-[60px] tracking-[-0.035em] text-white text-balance">{{ $title }}</h1>
            </div>
            <div class="flex flex-col gap-1 text-[22px] font-medium text-[#cfdbdc]">
                <p class="whitespace-nowrap">{{ $line }}</p>
                @if ($phone)<p class="text-white">Call or text {{ $phone }}</p>@endif
            </div>
        </div>
        <div class="absolute inset-y-0 right-0 w-[620px]">
            <img src="{{ $image }}" alt="" class="absolute inset-0 size-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-r from-gulf-800 via-gulf-800/30 to-transparent"></div>
        </div>
    </div>
</body>
</html>
