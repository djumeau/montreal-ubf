@props([
    'title' => null, // Page title, without the site name; null on the home page
    'description' => null, // Plain text or HTML: tags are stripped and the text cut to about 160 characters
    'image' => null, // Path under public/ or a full URL, for link previews (Facebook, WhatsApp, …)
    'type' => 'website', // Open Graph type: website, article, …
    'noindex' => false, // true keeps the page out of search engines (dashboards, login, forms)
    'structuredData' => null, // schema.org data for search engines, e.g. Event::structuredData(); none on noindex pages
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

    // hreflang: the page's address in each language (config/localized-routes.php), so search engines show each
    // visitor the version in their language. Same rule as the canonical URL: only the page number is kept. French,
    // the site's default language, is also the version for any other language (x-default). Pages with one address,
    // and pages kept out of search engines, have none
    $alternates = [];

    if (!$noindex) {
        $query = $page > 1 ? ['page' => $page] : [];

        foreach (['fr_CA' => 'fr-CA', 'en_CA' => 'en-CA'] as $alternate => $hreflang) {
            if ($url = \App\Support\LocalizedRoutes::url(request()->route(), $alternate, $query)) {
                $alternates[$hreflang] = $url;
            }
        }

        if ($alternates) {
            $alternates['x-default'] = $alternates['fr-CA'];
        }
    }

@endphp

<title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}">

@if ($noindex)
    <meta name="robots" content="noindex, nofollow">
@else
    <link rel="canonical" href="{{ $canonical }}">
@endif

@foreach ($alternates as $hreflang => $url)
    <link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $url }}">
@endforeach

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

{{-- Large link previews: a standard tag many apps read (Slack, Discord, iMessage...); it loads nothing and sends nothing --}}
    <meta name="twitter:card" content="summary_large_image">

@if ($structuredData && !$noindex)
    {{-- JSON-LD: what the page is about, for search engines (not shown on the page). JSON_HEX_TAG writes < and > as
         < and >, so a description holding "</script>" can't end the block early --}}
    <script type="application/ld+json">{!! json_encode($structuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endif
