# SEO

What search engines and link previews (Facebook, WhatsApp, …) see. Progress and the next steps are in [TODO.md](TODO.md); back to the [README](../README.md).

## The `seo` component

[components/seo.blade.php](../resources/views/components/seo.blade.php) is printed in every page's `<head>` by the layout. A page sets it through `<x-layout>`:

- `title` (the `title` slot): shown as "Montreal UBF | Page", or "CBU Montréal | Page" in French. The home page passes none: the words written on Manage Home Page follow the site's name (`SiteText::title()`);
- `description`: a page's own text from [lang/en_CA/seo.php](../lang/en_CA/seo.php) (`seo.pages.*`), or built from its data on event and Bible study pages; cut to about 160 characters. Pages that give none, the home page included, use the one written on Manage Home Page (`SiteText::description()`), else `seo.default_description`. The Events page names the next event open to everyone, Sunday services aside (`seo.next_event`), and uses `seo.pages.events` when there is none;
- `image`: the link-preview image, else the slide chosen on Manage Home Page (`HeroImages::shareImage()`, saved as a 1200×630 copy), else the church photo. `og:image:alt` says what that picture shows (`SiteText::imageAlt()`): the text written on Manage Home Page, cleared when the picture changes, or `seo.default_image_alt` for the church photo. A slide without a text, or a page's own image, has no such tag;
- `noindex`: keeps a page out of search engines. Dashboards, login, register and the study form have it; so do events for members only and Bible studies without a question sheet;
- `structuredData`: schema.org data in JSON-LD, left out on `noindex` pages. Event pages give `Event::structuredData()` (dates, place, images, description, organizer), Bible study pages `BibleStudy::breadcrumbData()`.

It also writes the canonical address (without the query string, except `?page=`), the hreflang tags (each page's address in both languages, French as `x-default`) and the Open Graph tags.

## Languages

The address decides the language: each public page has an English and a French address, paired in [config/localized-routes.php](../config/localized-routes.php) (see Localization in the [README](../README.md#localization)). The hreflang tags and the sitemap give both, so search engines show each visitor the version in their language.

## New public page

1. Add its two route names to [config/localized-routes.php](../config/localized-routes.php).
2. Add its English route name to `SitemapController::PAGES`.
3. Give it a `seo.pages.*` description in [lang/en_CA/seo.php](../lang/en_CA/seo.php) and [lang/fr_CA/seo.php](../lang/fr_CA/seo.php), passed as `<x-layout :description="…">`.
4. Add it to [config/analytics.php](../config/analytics.php).

## Sitemap and robots.txt

`/sitemap.xml` (`SitemapController`, [resources/views/sitemap.blade.php](../resources/views/sitemap.blade.php)) is built on each request: the public pages, public events and Bible studies with a question sheet, each in both languages with its other language's address. [public/robots.txt](../public/robots.txt) lets every crawler in and gives the sitemap's address.

## JSON API

The JSON API (`/api/events`, `/api/prayer-topics`, `/api/site`, see [API.md](API.md)) is for partner sites, not for search results: every response, errors included, sends `X-Robots-Tag: noindex` ([NoIndex middleware](../app/Http/Middleware/NoIndex.php), on the `api` group in [bootstrap/app.php](../bootstrap/app.php)). Google learns about the events from the JSON-LD of the event pages instead, built from the same data.

`robots.txt` doesn't block `/api/` on purpose: a blocked address is never fetched, so Google wouldn't see the header, and it can still be listed (without a description) when another site links to it.

## Event pages

Public events (minimum profile Guest) are indexed; their description comes from the event's description (written in Manage Schedule), and `Event::structuredData()` gives Google their dates, place (the church's address when an event has no location), images, description and organizer. Events for members only are `noindex`.

## Bible study pages

A study page is open to search engines once the study has a question sheet in either language (`BibleStudy::indexable()` / `isIndexable()`): it then loses its `noindex`, both language pages join `/sitemap.xml`, and its `<head>` carries breadcrumbs for Google (library › series › study, `BibleStudy::breadcrumbData()`). Until then a visitor from a search would find nothing to open, so it stays out. Its search description gives the passage, series and the languages of its question sheets (`seo.study_description` in [lang/en_CA/seo.php](../lang/en_CA/seo.php)).

## Search Console

A Domain property for `montreal.university-bible-fellowship.ca`, verified by a TXT record in the DNS (HostPapa Zone Editor) that must stay. The sitemap is submitted there (Indexing → Sitemaps). Check rich results (events, breadcrumbs) with Google's [Rich Results Test](https://search.google.com/test/rich-results).

## Domains

The site is `https://montreal.university-bible-fellowship.ca` (Force HTTPS in cPanel → Domains). `montrealubf.org` redirects there (301) through rules at the top of `/public_html/.htaccess` on the server, outside this repository; keep it, old links use it.

## Page speed

Measured with [PageSpeed Insights](https://pagespeed.web.dev) (results in [TODO.md](TODO.md)):

- `ImageOptimizer` resizes uploads to their slot and saves them as WebP; `images:optimize` (`/optimize-images`, Admin) does the same to images already on the site;
- pages preload their banner image (`preload-images` component), on phones the phone-sized one;
- [public/.htaccess](../public/.htaccess) lets browsers keep images 30 days and Vite's CSS/JS/fonts a year.
