@props([
    'mobile', // URL of the image phones show (below md, 768px)
    'desktop', // URL of the image larger screens show (md and up)
])

{{-- The first image of a page, shown as a CSS background (home page hero, page banners), fetched as soon as the page
     arrives and before other images: the browser would otherwise find it only once the CSS is ready. Each screen size
     fetches only its own. Goes in the page's <head> --}}
<link rel="preload" as="image" href="{{ $mobile }}" media="(max-width: 767.98px)" fetchpriority="high">
<link rel="preload" as="image" href="{{ $desktop }}" media="(min-width: 768px)" fetchpriority="high">
