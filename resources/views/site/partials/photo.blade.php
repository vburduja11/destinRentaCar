{{--
  A photo with AVIF first and WebP as the fallback (SEO part 1 performance), with its size so nothing shifts.
  `path` is the WebP under public/ ("images/fleet/toyota-camry.webp"); an .avif beside it is used when present.
  `small` + `smallWidth` add a smaller file for phones (srcset) with `sizes`.
--}}
@props(['path', 'alt' => '', 'width', 'height', 'small' => null, 'smallWidth' => null, 'sizes' => null])
@php
    $avif = fn (string $p) => is_file(public_path(preg_replace('/\.webp$/', '.avif', $p))) ? preg_replace('/\.webp$/', '.avif', $p) : null;
    $set = fn (string $big, ?string $little) => $little ? asset($little).' '.$smallWidth.'w, '.asset($big).' '.$width.'w' : asset($big);
    $bigAvif = $avif($path);
    $smallAvif = $small ? $avif($small) : null;
@endphp
<picture class="contents">
    @if ($bigAvif)
        <source type="image/avif" srcset="{{ $set($bigAvif, $smallAvif) }}" @if ($small && $sizes) sizes="{{ $sizes }}" @endif>
    @endif
    <img src="{{ asset($path) }}" @if ($small) srcset="{{ $set($path, $small) }}" @if ($sizes) sizes="{{ $sizes }}" @endif @endif width="{{ $width }}" height="{{ $height }}" alt="{{ $alt }}" {{ $attributes->merge(['decoding' => 'async']) }}>
</picture>
