# To do

Open work on the Montreal UBF site, grouped like the [README](../README.md). Check an item off (`- [x]`) when it is deployed, and move it to **Done** with its date.

See also [project-spec.md](project-spec.md), the original 2026 Francophone Bible Conference spec the site grew out of.

## SEO

Done so far: page titles and descriptions, link-preview image (Manage Home Page), noindex on private pages, domain redirects and HTTPS, Search Console, language in the URL (`/en`, `/nous-joindre`) with hreflang tags, `/sitemap.xml` listed in `robots.txt` and submitted in Search Console.

- [ ] **Event details for Google (JSON-LD)** on public event pages: name, dates, place (the church's address when an event has no location), images, description, organizer.
  - [x] A. `Event::structuredData()` and the church's address in `lang/*/seo.php`
  - [x] B. Print it in the page's `<head>` (`seo` component and layout)
  - [x] C. Pass it from the event page, public events only
  - [x] D. Tests (`tests/Feature/EventStructuredDataTest.php`)
  - [ ] Commit and deploy
  - [ ] Check a live event page with Google's [Rich Results Test](https://search.google.com/test/rich-results)
- [ ] **Page speed**: run PageSpeed Insights on the home page and an event page; reduce the banner image weight and lazy-load images below the fold.
- [ ] **Bible study pages**: show real content (summary, passage, downloads), then remove their `noindex` and add them to the sitemap.
- [ ] **Monthly Search Console check**: set up a monthly reminder (Indexing → Pages, Sitemaps, Performance).
- [ ] **Main site** (https://www.university-bible-fellowship.ca): when it is rebuilt, link to the Montreal site.

## Public site

### Events

- [ ] **CBFE 2026 location**: add the street, "CEGEP John Abbott College, 21 275 chemin Lakeshore, Sainte-Anne-de-Bellevue, QC H9X 3L9", in Manage Schedule (Google shows the address).
- [ ] **Event descriptions**: Christmas 2026 and most other events have none; Google and link previews use it.

## Dashboard

### Manage Schedule

- [ ] **Description and post-event summary fields** (English and French). Today they can only be written in `database/seeders/data/events.php`, which reaches the database only through the event seeder, and the seeder replaces every event. Use rich text as the event page shows it (see `SafeHtml`).

## Deployment

- [ ] **Event seeder**: never run `/run-event-seeder` on the live site. It empties the events and event attachments tables and reloads `database/seeders/data/events.php`, losing every change made in Manage Schedule since. It stays in the commented-out block of `routes/web.php`. Consider marking `events.php` as initial data only.

## Documentation

- [ ] **README**: add an SEO section (the `seo` component, `config/localized-routes.php`, the sitemap, `robots.txt`), mention `/en` and `/nous-joindre` under Localization, and the link-preview image under Manage Home Page.
- [ ] **project-spec.md**: mark it as the original 2026 conference spec (historical), since the site has grown past it.

## Done

- 2026-12-05: sitemap (`/sitemap.xml`) and its line in `robots.txt`; submitted in Search Console
- 2026-12-04: language in the URL, hreflang tags
- 2026-12-04: domain redirects, HTTPS, Search Console verification
- 2026-12-03: page titles and descriptions, link-preview image, noindex on private pages
