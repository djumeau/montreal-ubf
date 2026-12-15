# To do

Open work on the Montreal UBF site, grouped like the [README](../README.md). Check an item off (`- [x]`) when it is deployed, and move it to **Done** with its date.

## SEO

Done so far: page titles and descriptions, link-preview image (Manage Home Page), noindex on private pages, domain redirects and HTTPS, Search Console, language in the URL (`/en`, `/nous-joindre`) with hreflang tags, `/sitemap.xml` listed in `robots.txt` and submitted in Search Console, event details (JSON-LD), page speed, Bible study pages (sitemap, breadcrumbs).

- [x] **Event details for Google (JSON-LD)** on public event pages: name, dates, place (the church's address when an event has no location), images, description, organizer.
  - [x] A. `Event::structuredData()` and the church's address in `lang/*/seo.php`
  - [x] B. Print it in the page's `<head>` (`seo` component and layout)
  - [x] C. Pass it from the event page, public events only
  - [x] D. Tests (`tests/Feature/EventStructuredDataTest.php`)
  - [x] Commit and deploy
  - [x] Check a live event page with Google's [Rich Results Test](https://search.google.com/test/rich-results): 1 valid Event, 2026-12-05 (optional fields missing: description, offers, performer). `offers` skipped on purpose (2026-12-05): admission is free but offerings are welcome, and conferences on location have a fee; add it only if Google asks for it
- [x] **Page speed** ([PageSpeed Insights](https://pagespeed.web.dev), Mobile): home 68 to 98, LCP 17.6 s to 2.3 s; Accessibility, Best Practices, SEO 100. Optional later: lighter Font Awesome for a faster first paint (render-blocking CSS, font display)
  - [x] 1. Baseline, 2026-12-05:

    | Page | Performance | Accessibility | SEO | LCP | Speed Index | Page weight |
    |---|---|---|---|---|---|---|
    | Home `/` | 68 | 83 | 92 | 17.6 s | 5.3 s | 4,566 KiB |
    | Event `/evenements/4` | 85 | 94 | 100 | 4.4 s | 1.8 s | |

    After step 3, 2026-12-05:

    | Page | Performance | Accessibility | SEO | LCP | Speed Index | Page weight |
    |---|---|---|---|---|---|---|
    | Home `/` | 70 | 83 | 92 | 10.1 s | 4.9 s | 2,725 KiB |
    | Event `/evenements/4` | 84 | 94 | 100 | 4.1 s | 4.4 s | |

    After step 4, 2026-12-05:

    | Page | Performance | Accessibility | SEO | LCP | Speed Index | Page weight |
    |---|---|---|---|---|---|---|
    | Home `/` | 88 | 83 | 92 | 3.3 s | 4.9 s | |
    | Event `/evenements/4` | 85 | 94 | 100 | 3.9 s | 4.6 s | |

    After step 3b, 2026-12-05:

    | Page | Performance | Accessibility | SEO | LCP | Speed Index | Page weight |
    |---|---|---|---|---|---|---|
    | Home `/` | 86 | 83 | 92 | 3.5 s | 3.4 s | |

    After step 5, 2026-12-05 ("Use efficient cache lifetimes" gone):

    | Page | Performance | Accessibility | SEO | LCP | Speed Index | Page weight |
    |---|---|---|---|---|---|---|
    | Home `/` | 82 | 83 | 92 | 4.2 s | 5.0 s | |

    After step 6, 2026-12-05:

    | Page | Performance | Accessibility | SEO | LCP | Speed Index | Page weight |
    |---|---|---|---|---|---|---|
    | Home `/` | 84 | 96 | 100 | 4.2 s | 3.3 s | |
    | Event `/events/4` | 88 | 100 | 100 | | | |
    | Home `/`, QR link fixed | 79 | 100 | 100 | 4.7 s | 5.1 s | |
    | Home `/`, after step 8 (first slide: Mount Royal cross) | 98 | 100 | 100 | 2.3 s | 2.9 s | |

  - [x] 2. Optimize images on upload (`App\Support\ImageOptimizer`: resize to the slot, WebP, 10 MB uploads; forms check the 16 MB request size)
  - [x] 3. Recompress the images already on the server: `/optimize-images` (Admin), then `?apply=1` until done (305 images, 2026-12-05)
    - [x] Delete `storage/app/private/image-backups` once the images are checked, 2026-12-08
  - [x] 3b. Optimize `public/images` (in Git) locally and commit: 15 images resized and recompressed, same names and formats (3,254 KB to 1,236 KB)
  - [x] 4. Page loading: fetch the first banner early, phone-sized images on phones, lazy-load the rest
  - [x] 5. Browser caching (`public/.htaccess`): images 30 days, Vite CSS/JS/fonts 1 year; home slides 1 year (`HomeController`)
  - [x] 6. Alt text and accessible names: menu button, card images, QR codes, footer map (`tests/Feature/AccessibilityTest.php`)
  - [x] 7. Measure again (after step 6 above)
  - [x] 8. Smaller mobile slides (900 px, `slide-mobile` in `ImageOptimizer::SIZES`); existing ones redone with `/optimize-images?apply=1`
- [x] **Bible study pages**: show real content, then remove their `noindex` and add them to the sitemap (docs/FEATURES.md, docs/SEO.md). Next: watch them move to "Indexed" in Search Console (Page indexing, and Enhancements → Breadcrumbs).
  - [x] A. The page: banner, passage (Bible Gateway), series, downloads in the page's language, previous / next (`BibleStudyController::show`, `tests/Feature/BibleStudyPageTest.php`)
  - [x] B. Links: library cards (image and title) and the home page's upcoming study (`BibleStudy::page_url`)
  - [x] Try it locally, then commit and deploy (with the `public/build` upload), 2026-12-05
  - [x] D. Let Google in: studies with a question sheet (either language) lose `noindex` and join the sitemap (`BibleStudy::indexable()`); search description from the passage, series and sheet languages
  - [x] D6. Breadcrumbs for Google (JSON-LD `BreadcrumbList`: library › series › study, `BibleStudy::breadcrumbData()`); Rich Results Test on `/etudes-bibliques/74`: 1 valid item, 2026-12-08
  - [x] Commit and deploy, then check the sitemap in Search Console: processed successfully, 186 pages (46 before, so 70 studies with a question sheet), 2026-12-08
  - [x] E. README and TODO, 2026-12-08
  - Skipped for now (2026-12-05): a summary field per study (database change); a "when we study it" list of dates
- [x] **Monthly Search Console check**: a Claude scheduled task checks the live site on the 1st of each month at 9:00 and emails what to look at in Search Console (https://claude.ai/code/routines/trig_01RvkRbtY7GgzTaejiubvdsa). It reads the open items in this file.
- [ ] **Main site** (https://www.university-bible-fellowship.ca): when it is rebuilt, link to the Montreal site.
- [ ] **JSON API kept out of search results**: every `/api/...` response, errors included, sends `X-Robots-Tag: noindex` (`NoIndex` middleware, tests in `tests/Feature/Api/NoIndexTest.php`)
  - [ ] Commit and deploy
  - [ ] Check the live header: `curl -I https://montreal.university-bible-fellowship.ca/api/events` shows `X-Robots-Tag: noindex`
- [ ] **Church details for Google (JSON-LD `Church`)** on the home page: name, address, image, Sunday service; later, the main site as its parent organization

## Public site

### Events

- [ ] **Event descriptions**: Google and link previews use them. Christmas 2026 written 2026-12-08 (Rich Results Test on `/events/4`: 1 valid Event, non-critical issues only); most other events still have none.

## Dashboard

### Manage Schedule

- [x] **Description and post-event summary fields** (English and French), in a Description and summary modal opened from the Event modal. Until now they could only be written in `database/seeders/data/events.php`, which reaches the database only through the event seeder, and the seeder replaces every event.
  - [x] A. Saving: `PUT /manage-schedule/{event}/text` (`ScheduleController::updateText`), cleaned with `SafeHtml`
  - [x] B. Rich text editor component (`inputs.rich-text`, `richText` in `app.js`)
  - [x] C. The modal (`manage-schedule/text-modal.blade.php`) and its button beside the paperclip
  - [x] Try it locally, then commit and deploy (with the `public/build` upload), 2026-12-05
  - [x] D. README (Manage Schedule)
  - [x] Write the Christmas 2026 description, and fix the CBFE summary's `**By Philip Wong**`, 2026-12-08 (the other events: see Public site, Events)

## Deployment

- [x] **Event seeder**: it loaded the first events once, when the site was set up; it isn't needed after that. Events are managed in Manage Schedule only. `/run-event-seeder` stays in the commented-out block of `routes/web.php` and is not to be used: it would empty the events and event attachments tables and reload `database/seeders/data/events.php`, losing every change made since.

## Documentation

- [x] **README**: add an SEO section (the `seo` component, `config/localized-routes.php`, the sitemap, `robots.txt`), mention `/en` and `/nous-joindre` under Localization, and the link-preview image under Manage Home Page.
- [x] **README split**: details moved to `docs/FEATURES.md`, `SEO.md`, `DEPLOYMENT.md` and `ANALYTICS.md`, listed in the README's Documentation section; `project-spec.md` (the original 2026 conference spec) removed, 2026-12-08.

## Done

- 2026-12-14: description of the link-preview picture (`og:image:alt`), editable in Manage Home Page
- 2026-12-14: home page title and site description editable in Manage Home Page (`SiteText`); the Events page description names the next event
- 2026-12-08: description and post-event summary fields in Manage Schedule; Christmas 2026 description written; image backups deleted
- 2026-12-08: README SEO section, `/en` and `/nous-joindre` under Localization, link-preview image under Manage Home Page
- 2026-12-08: Bible study pages: their own page, open to search engines once a study has a question sheet (sitemap 46 to 186 pages), search description, breadcrumbs
- 2026-12-05: page speed (steps 1 to 8): home page Performance 68 to 98, Accessibility and SEO 100
- 2026-12-05: event details for Google (JSON-LD) on public event pages
- 2026-12-05: sitemap (`/sitemap.xml`) and its line in `robots.txt`; submitted in Search Console
- 2026-12-04: language in the URL, hreflang tags
- 2026-12-04: domain redirects, HTTPS, Search Console verification
- 2026-12-03: page titles and descriptions, link-preview image, noindex on private pages
