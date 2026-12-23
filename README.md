# Montreal UBF

A bilingual (English / French) Laravel web app for the Montreal University Bible Fellowship (CBU Montréal) community: public pages, a Bible study library with downloadable question sheets, a weekly schedule of events, and a role-based dashboard where leaders manage the site's content.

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

## Documentation

The details live in [docs](docs):

| File | What it covers |
|---|---|
| [docs/FEATURES.md](docs/FEATURES.md) | How some features work in detail: Bible study pages, event descriptions and summaries |
| [docs/Features - Import Next Week's calendar events.md](<docs/Features - Import Next Week's calendar events.md>) | Import Calendar Events (Manage Schedule): connecting Google Calendar, how events are added |
| [docs/SEO.md](docs/SEO.md) | Search engines and link previews: the `seo` component, the sitemap, Google's data (JSON-LD), Search Console, domains, page speed |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Updating the live site, the maintenance routes, the cron job for scheduled tasks |
| [docs/ANALYTICS.md](docs/ANALYTICS.md) | Running the site's own analytics: settings, location databases, bot filtering |
| [docs/API.md](docs/API.md) | The JSON API (events, prayer topics, the site's name and image) and how a partner site connects to it; tokens |
| [docs/ANALYTICS_IMPLEMENTATION.md](docs/ANALYTICS_IMPLEMENTATION.md) | The analytics specification and the decisions taken |
| [docs/TODO.md](docs/TODO.md) | Open work, progress and what was done when |

## Features

### Public site

- **Home**: hero slideshow, events featured on the home page, and the Bible study of the next Sunday service with its question sheets.
- **About, Giving, Contact, Privacy policy**: the contact form stores inquiries for the dashboard.
- **Events**: list and detail pages, with images and downloadable attachments.
- **Bible studies**: library browsable by series, book or keyword; question sheets in the visitor's language, other files for signed-in users. Each study has its own page (`/bible-studies/{id}`, `/etudes-bibliques/{id}`), see [docs/FEATURES.md](docs/FEATURES.md#bible-study-pages).
- **Bible study schedule**: the upcoming weekly studies.

Search engines see the public pages in both languages; see [docs/SEO.md](docs/SEO.md).

### Dashboard (signed-in users)

Access depends on the user's role, from lowest to highest: Guest, User, Music, Member, Leader, Elder, Admin ([app/Enums/Role.php](app/Enums/Role.php)).

| Page | Manages |
|---|---|
| Profile | Name, password and profile picture |
| Manage Users | Accounts, roles and password resets |
| Manage Series | Study series, their related book and images (desktop, mobile, square) |
| Manage Studies | Bible studies, their images and PDF/DOCX attachments per language |
| Manage Schedule | Events (Sunday services, Bible studies, activities), weekly copying, images and attachments, description and post-event summary ([docs/FEATURES.md](docs/FEATURES.md#event-descriptions-and-summaries)) |
| Manage Inquiries | Messages from the contact form |
| Manage Prayer Topics | Prayer topics and their order |
| Manage Home Page | Hero slideshow images, the slide used as the link-preview image, and the home page title, site description and picture description for search results and link previews ([docs/SEO.md](docs/SEO.md#the-seo-component)) |
| Analytics | Visits and downloads, Admin and Elder ([docs/ANALYTICS.md](docs/ANALYTICS.md)) |
| API Access | Tokens for partner websites reading the JSON API, Admin only ([docs/API.md](docs/API.md)) |
| Maintenance | Clear caches and run migrations after a deploy, the site's features with a Word download, and a flag when the Privacy Policy needs updating, Admin only ([docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)) |

## Project Structure Notes

- [app/Http/Controllers](app/Http/Controllers): one controller per feature area; dashboard pages are served by `DashboardController`, `ScheduleController`, `InquiryController` and `PrayerTopicsController`.
- [app/Models](app/Models): `BibleBook`, `StudySeries`, `BibleStudy`, `StudyAttachment`, `Event`, `EventAttachment`, `Inquiry`, `PrayerTopic`, `User`.
- [app/Enums](app/Enums): roles, event categories, inquiry types and prayer categories.
- [app/Support](app/Support): helpers such as `HeroImages`, `StudyStorage`, `SafeHtml` and `ImageOptimizer`.
- [resources/views/pages](resources/views/pages): Blade pages grouped by feature; dashboard pages are in `pages/dashboards`.
- [resources/views/components](resources/views/components): shared Blade components (header, home page sections, form inputs including the rich text editor, image previews, the `seo` component...).
- [docs](docs): project documentation (see [Documentation](#documentation)).

### File storage

- **Images** (public): `storage/app/public/images/...`, served through the `public/storage` link. Study images are stored by series and passage, e.g. `images/john_2026/jn_01.01-18/`.
- **Documents** (private): `storage/app/private/documents/...`, served through `/documents/{attachment}` so access rules and view counts apply.
- Uploaded file names are kept but made safe: lower case, no accents, spaces turned into `_`.

## Deployment

Production runs on shared cPanel hosting with no SSH access. In short: push to GitHub, click **Update from Remote** in cPanel → Git Version Control, upload `public/build/` (or `vendor/`) when it changed, then click **Clear caches** (and **Run migrations** when a migration was deployed) on the dashboard's Maintenance page, or visit `/clear-all`. The full steps, the maintenance routes and the cron job are in [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).
