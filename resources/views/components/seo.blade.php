@props([
    'title' => null, // Page title, without the site name; null on the home page
    'description' => null, // Plain text or HTML: tags are stripped and the text cut to about 160 characters
    'image' => null, // Path under public/ or a full URL, for link previews (Facebook, WhatsApp, …)
    'type' => 'website', // Open Graph type: website, article, …
    'noindex' => false, // true keeps the page out of search engines (dashboards, login, forms)
])

@php

    $siteName = __('seo.site_name');

    // Plain text, whether given as an attribute or as a <x-slot name="title"> (already escaped HTML)
    $title = \Illuminate\Support\Str::squish(html_entity_decode(strip_tags((string) $title), ENT_QUOTES)) ?: null;

    $fullTitle = filled($title) ? $siteName . ' | ' . $title : $siteName;

    $metaDescription = \Illuminate\Support\Str::of(
        strip_tags(html_entity_decode((string) ($description ?: __('seo.default_description')))),
    )
        ->squish()
        ->limit(160, '…')
        ->toString();

    // Image of link previews: the page's own, else the slide chosen on Manage Home Page, else the site's photo
    $imageWidth = $imageHeight = null;

    if ($image) {
        $imageUrl = \Illuminate\Support\Str::startsWith($image, ['http://', 'https://'])
            ? $image
            : asset(ltrim($image, './'));
    } elseif ($shareImage = \App\Support\HeroImages::shareImage()) {
        ['url' => $imageUrl, 'width' => $imageWidth, 'height' => $imageHeight] = $shareImage;
    } else {
        $imageUrl = asset('images/ministry/2026-08-11_mtl_ubf.jpeg');
        [$imageWidth, $imageHeight] = @getimagesize(public_path('images/ministry/2026-08-11_mtl_ubf.jpeg')) ?: [null, null];
    }

    // Canonical URL: the page without its query string, except the page number of a paginated list
    $page = (int) request()->query('page', 1);
    $canonical = url()->current() . ($page > 1 ? '?page=' . $page : '');

    // en_CA / fr_CA are already in the Open Graph locale format
    $locale = app()->getLocale();
    $alternateLocale = $locale === 'fr_CA' ? 'en_CA' : 'fr_CA';

@endphp

<title>{{ $fullTitle }}</title>
<meta name="description" content="{{ $metaDescription }}">

@if ($noindex)
    <meta name="robots" content="noindex, nofollow">
@else
    <link rel="canonical" href="{{ $canonical }}">
@endif

{{-- Open Graph: link previews on Facebook, Messenger, WhatsApp, LinkedIn, iMessage, … --}}
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:type" content="{{ $type }}">
<meta property="og:title" content="{{ $title ?: $siteName }}">
<meta property="og:description" content="{{ $metaDescription }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:image" content="{{ $imageUrl }}">
@if ($imageWidth && $imageHeight)
    {{-- Lets Facebook show the picture from the first share, before it has fetched the image --}}
    <meta property="og:image:width" content="{{ $imageWidth }}">
    <meta property="og:image:height" content="{{ $imageHeight }}">
@endif
<meta property="og:locale" content="{{ $locale }}">
<meta property="og:locale:alternate" content="{{ $alternateLocale }}">

{{-- Twitter / X --}}
<meta name="twitter:card" content="summary_large_image">
