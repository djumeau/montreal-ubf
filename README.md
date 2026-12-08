# Montreal UBF

A bilingual (English / French) Laravel web app for the Montreal University Bible Fellowship (CBU Montréal) community: public pages, a Bible study library with downloadable question sheets, a weekly schedule of events, and a role-based dashboard where leaders manage the site's content.

See [project-spec.md](docs/project-spec.md) for the original product spec (the 2026 Francophone Bible Conference site) that this project grew out of.

## Tech Stack

- **Backend:** Laravel 13 (PHP 8.3+), SQLite by default, database queue
- **Frontend:** Blade views and components, Alpine.js, Tailwind CSS v4, Vite, GSAP, Font Awesome
- **Testing:** PHPUnit (feature tests in [tests/Feature](tests/Feature))

## Requirements

- PHP 8.3+
- Composer
- Node.js 22+ and npm
- [Laravel Herd](https://herd.laravel.com/) (recommended for local development) or any PHP dev server

## Getting Started

```bash
composer install
npm install

cp .env.example .env
php artisan key:generate

touch database/database.sqlite
php artisan migrate
php artisan storage:link
```

### Run the app

With Herd, the site is served automatically at its `.test` domain, so you only need Vite (and the queue listener if you're testing anything that sends mail):

```bash
npm run dev
php artisan queue:listen
```

Without Herd, `composer dev` starts the PHP server, the queue listener and Vite together (using `concurrently`).

### Build frontend assets for production

```bash
npm run build
```

## Testing

```bash
composer test     # or: php artisan test
```

## Localization

Every public page has an English (`en_CA`) and a French (`fr_CA`) route, e.g. `/events` and `/evenements`, `/manage-studies` and `/gerer-etudes`, `/en` and `/` for the home page, `/contact` and `/nous-joindre`. The address decides the language (`SetLocale`), whatever the cookie says; the two names of each page are paired in [config/localized-routes.php](config/localized-routes.php), which the language switch, the hreflang tags and the sitemap use. French is the default: `/` sends visitors whose cookie says English to `/en`. Translation strings live in [lang/en_CA](lang/en_CA) and [lang/fr_CA](lang/fr_CA), and `/language/{locale}` switches language (`SwitchLanguageController`). Content such as study titles, series names and events is stored in both languages.

## Features

### Public site

- **Home**: hero slideshow, events featured on the home page, and the Bible study of the next Sunday service with its question sheets.
- **About, Giving, Contact, Privacy policy**: the contact form stores inquiries for the dashboard.
- **Events**: list and detail pages, with images and downloadable attachments.
- **Bible studies**: library browsable by series, book or keyword; question sheets in the visitor's language, other files for signed-in users. Each study has its own page (`/bible-studies/{id}`, `/etudes-bibliques/{id}`), see below.
- **Bible study schedule**: the upcoming weekly studies.

**Bible study pages.** A study's page (`BibleStudyController::show`, [pages/bible-studies/show.blade.php](resources/views/pages/bible-studies/show.blade.php)) shows its banner image (the series' when it has none), title and passage, links back to the library and to its series, the passage in Bible Gateway (NIV / SG21), its files in the page's language with the library's rules (question sheets for everyone, lectures and other files from the User role up, a note on how many are hidden), and the previous / next study of its series. When it has no files in that language, it points to the other language's page. Library cards (image and title) and the home page's upcoming study link to it (`BibleStudy::page_url`).

A study page is open to search engines once the study has a question sheet in either language (`BibleStudy::indexable()` / `isIndexable()`): it then loses its `noindex`, both language pages join `/sitemap.xml`, and its `<head>` carries breadcrumbs for Google (library › series › study, `BibleStudy::breadcrumbData()`). Until then a visitor from a search would find nothing to open, so it stays out. Its search description gives the passage, series and the languages of its question sheets (`seo.study_description` in [lang/en_CA/seo.php](lang/en_CA/seo.php)).

### Dashboard (signed-in users)

Access depends on the user's role, from lowest to highest: Guest, User, Music, Member, Leader, Elder, Admin ([app/Enums/Role.php](app/Enums/Role.php)).

| Page | Manages |
|---|---|
| Profile | Name, password and profile picture |
| Manage Users | Accounts, roles and password resets |
| Manage Series | Study series, their related book and images (desktop, mobile, square) |
| Manage Studies | Bible studies, their images and PDF/DOCX attachments per language |
| Manage Schedule | Events (Sunday services, Bible studies, activities), weekly copying, images and attachments, description and post-event summary |
| Manage Inquiries | Messages from the contact form |
| Manage Prayer Topics | Prayer topics and their order |
| Manage Home Page | Hero slideshow images, and the slide used as the link-preview image (see SEO) |

**Event descriptions and summaries.** In Manage Schedule, the Event modal's **Description and summary** button (beside the paperclip, for an event already saved) opens a modal with English and French tabs, each with a Description and a Summary (after the event). The editor ([components/inputs/rich-text.blade.php](resources/views/components/inputs/rich-text.blade.php), `richText` in [resources/js/app.js](resources/js/app.js)) writes paragraphs, bold, italic, underline, headings, lists and links; pasted text comes in as plain text. `ScheduleController::updateText` cleans it with `SafeHtml` and saves an emptied field as none. The event page shows them, and the description also feeds its search description and Google's event data (JSON-LD). The event seeder only loaded the first events when the site was set up; running it again would replace every event.

## SEO

What search engines and link previews (Facebook, WhatsApp, …) see. Progress and the next steps are in [docs/TODO.md](docs/TODO.md).

- **The `seo` component** ([components/seo.blade.php](resources/views/components/seo.blade.php)), printed in every page's `<head>` by the layout. A page sets it through `<x-layout>`:
  - `title` (the `title` slot): shown as "Montreal UBF | Page", or "CBU Montréal | Page" in French;
  - `description`: a page's own text from [lang/en_CA/seo.php](lang/en_CA/seo.php) (`seo.pages.*`), or built from its data on event and Bible study pages; cut to about 160 characters, the site's default otherwise;
  - `image`: the link-preview image, else the slide chosen on Manage Home Page (`HeroImages::shareImage()`, saved as a 1200×630 copy), else the church photo;
  - `noindex`: keeps a page out of search engines. Dashboards, login, register and the study form have it; so do events for members only and Bible studies without a question sheet;
  - `structuredData`: schema.org data in JSON-LD, left out on `noindex` pages. Event pages give `Event::structuredData()` (dates, place, images, description, organizer), Bible study pages `BibleStudy::breadcrumbData()`.

  It also writes the canonical address (without the query string, except `?page=`), the hreflang tags (each page's address in both languages, French as `x-default`) and the Open Graph tags.
- **New public page**: add its two route names to [config/localized-routes.php](config/localized-routes.php) and its English name to `SitemapController::PAGES`, give it a `seo.pages.*` description in both languages, and add it to [config/analytics.php](config/analytics.php).
- **Sitemap**: `/sitemap.xml` (`SitemapController`, [resources/views/sitemap.blade.php](resources/views/sitemap.blade.php)), built on each request: the public pages, public events and Bible studies with a question sheet, each in both languages with its other language's address. [public/robots.txt](public/robots.txt) lets every crawler in and gives the sitemap's address.
- **Search Console**: a Domain property for `montreal.university-bible-fellowship.ca`, verified by a TXT record in the DNS (HostPapa Zone Editor) that must stay. The sitemap is submitted there. Check rich results with Google's [Rich Results Test](https://search.google.com/test/rich-results).
- **Domains**: the site is `https://montreal.university-bible-fellowship.ca` (Force HTTPS in cPanel → Domains). `montrealubf.org` redirects there (301) through rules at the top of `/public_html/.htaccess` on the server, outside this repository; keep it, old links use it.
- **Page speed** ([PageSpeed Insights](https://pagespeed.web.dev)):
  - `ImageOptimizer` resizes uploads to their slot and saves them as WebP; `images:optimize` (`/optimize-images`, Admin) does the same to images already on the site;
  - pages preload their banner image (`preload-images` component), on phones the phone-sized one;
  - [public/.htaccess](public/.htaccess) lets browsers keep images 30 days and Vite's CSS/JS/fonts a year.

## Project Structure Notes

- [app/Http/Controllers](app/Http/Controllers): one controller per feature area; dashboard pages are served by `DashboardController`, `ScheduleController`, `InquiryController` and `PrayerTopicsController`.
- [app/Models](app/Models): `BibleBook`, `StudySeries`, `BibleStudy`, `StudyAttachment`, `Event`, `EventAttachment`, `Inquiry`, `PrayerTopic`, `User`.
- [app/Enums](app/Enums): roles, event categories, inquiry types and prayer categories.
- [app/Support](app/Support): helpers such as `HeroImages`, `StudyStorage` and `SafeHtml`.
- [resources/views/pages](resources/views/pages): Blade pages grouped by feature; dashboard pages are in `pages/dashboards`.
- [resources/views/components](resources/views/components): shared Blade components (header, home page sections, form inputs including the rich text editor, image previews...).
- [docs](docs): project documentation.

### File storage

- **Images** (public): `storage/app/public/images/...`, served through the `public/storage` link. Study images are stored by series and passage, e.g. `images/john_2026/jn_01.01-18/`.
- **Documents** (private): `storage/app/private/documents/...`, served through `/documents/{attachment}` so access rules and view counts apply.
- Uploaded file names are kept but made safe: lower case, no accents, spaces turned into `_`.

## Deployment

Production runs on shared cPanel hosting with no SSH access:

1. Push to GitHub, then in cPanel → **Git Version Control**, click **Update from Remote**.
2. `vendor/`, `public/build/` and `storage/app/` are not in Git, so upload them through File Manager when they change:
   - after `composer update`: run `composer install --no-dev --optimize-autoloader`, zip `vendor/`, then run `composer install` to restore dev tools locally;
   - after any CSS/JS or Blade class change: `npm run build`, then zip `public/build/`.
   - Zip with `tar -a -cf name.zip *` from **inside** the folder, and extract the zip **inside** the matching folder on the server.
3. Log in, then visit `/clear-all` to clear Laravel's caches.

### Maintenance routes

[routes/web.php](routes/web.php) has a few helper routes that run Artisan over HTTP, since the server has no shell:

- `/clear-all`: always on, signed-in users only; clears caches (`optimize:clear`).
- `/migration-status`: always on, signed-in users only; lists migrations as Ran / Pending.
- `/run-migrations`, `/run-seeders`, `/fresh-migrations`, `/reset-migrations`, `/repair-storage` and the seeder routes: in a commented-out block. Uncomment only for the one deploy that needs them, then comment them out again. **`/run-seeders`, `/fresh-migrations` and `/reset-migrations` wipe live data**, and some of these routes don't require sign-in.
- `/run-analytics-close-month` and `/run-geoip-update`: in the same commented-out block, signed-in users only; a fallback for the two scheduled analytics tasks if the cron job isn't running.

### Scheduled tasks (cron)

[routes/console.php](routes/console.php) schedules two analytics tasks (Montreal time):

- `analytics:close-month`, daily at 00:30: summarizes each finished month, then deletes its detailed rows. It catches up by itself on missed days or months.
- `analytics:update-geoip`, Wednesdays at 03:00: downloads the latest MaxMind GeoLite2 City and ASN databases, each only when MaxMind has a newer one.

They need one cron job in cPanel → **Cron Jobs**, with **Common Settings → Once Per Fifteen Minutes** (`*/15 * * * *`; a single number in Minute, e.g. `5`, would run it only once an hour and miss the task times). Command:

```
cd /home/ACCOUNT/SITE-FOLDER && /opt/alt/php84/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

- `/home/ACCOUNT/SITE-FOLDER`: the folder holding `artisan` (the home directory is shown in cPanel's **General Information** panel).
- `/opt/alt/php84/usr/bin/php`: the server runs CloudLinux, so cron jobs need its command-line PHP. `/usr/local/bin/ea-php84` and `/opt/cpanel/ea-php84/...` don't exist there, and the default `php` is a web (cgi-fcgi) build. Change `84` to follow the site's PHP version.
- The task times fall on a quarter hour, so a 15-minute cron always reaches them.

**Testing a change to the cron job**: temporarily send the output to a file instead of `/dev/null`, e.g. `>> /home/ACCOUNT/cron-test.log 2>&1`, set Minute to `*` (every minute), and read the file in File Manager. `No scheduled commands are ready to run.` means it works; "No such file or directory" means a wrong folder or PHP path. Then set Minute back to `*/15`, restore `/dev/null` and delete the file.

**Checking it later**: the output isn't kept, but `storage/logs/laravel.log` gets an `Analytics: close-month` line each night at 00:30, and `Analytics: GeoLite2 database updated` when a newer database was installed, with its edition (City or ASN); a `.sha256` file appears next to each `.mmdb` in `storage/app/geoip/` after its first update.

### Analytics

First-party analytics of the public pages and the Bible study downloads, on the **Analytics** / **Statistiques du site** dashboard page (Admin and Elder). See [docs/ANALYTICS_IMPLEMENTATION.md](docs/ANALYTICS_IMPLEMENTATION.md).

- **Settings** in `.env` (see `.env.example`): `ANALYTICS_ENABLED`, `ANALYTICS_KEEP_CLOSED_MONTHS` (0: a month's details are deleted once it is summarized; 1: kept one more month), `MAXMIND_ACCOUNT_ID` and `MAXMIND_LICENSE_KEY` (never commit them). `ANALYTICS_TEST_IP` is for local development only.
- **Location and network databases**: `storage/app/geoip/GeoLite2-City.mmdb` (places) and `storage/app/geoip/GeoLite2-ASN.mmdb` (who owns each IP address, to leave out data centres), not in Git. Upload them once through File Manager (MaxMind account → Download files → GeoLite City and GeoLite ASN, *GeoIP2 Binary (.mmdb)*, extract the `.mmdb` from each `.tar.gz`); the weekly task then keeps both current. Without the City file, places are unknown; without the ASN file, visits from data centres are counted and each counted visit logs a warning.
- **Bot filtering**: besides known bot names, a visit isn't counted if the browser doesn't send what a real browser sends (`ANALYTICS_REQUIRE_BROWSER_HEADERS`), if it comes from a data centre (`ANALYTICS_EXCLUDE_HOSTING`), or if the page didn't stay visible 3 seconds (a small script then sends `POST /analytics/view`). A download counts only if the same visitor had a counted page view that day (`ANALYTICS_DOWNLOADS_NEED_PAGE_VIEW`). All three settings default to on; details in `config/analytics.php`. To test on the live site, use a private window: Admin and Elder visits aren't counted.
- **Nothing to configure for visitors**: no cookie is set and no outside service is called; the privacy policy describes what is recorded.
