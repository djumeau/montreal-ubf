{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
{{-- Sitemap for search engines (see SitemapController): https://www.sitemaps.org/protocol.html; the xhtml:link lines
     give each page's other language version (https://developers.google.com/search/docs/specialty/international/localized-versions) --}}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
@foreach ($entries as $entry)
    <url>
        <loc>{{ $entry['loc'] }}</loc>
@if ($entry['lastmod'])
        <lastmod>{{ $entry['lastmod']->toAtomString() }}</lastmod>
@endif
@foreach ($entry['alternates'] as $hreflang => $url)
        <xhtml:link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $url }}"/>
@endforeach
    </url>
@endforeach
</urlset>
