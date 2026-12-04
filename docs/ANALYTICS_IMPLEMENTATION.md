# Montreal UBF --- Analytics Implementation Specification

**Document:** `ANALYTICS_IMPLEMENTATION.md`\
**Project:** Montreal UBF website\
**Status:** Implemented on branch `feature/analytics` (November 2026); see section 12 for the decisions taken\
**Audience:** Claude AI, Laravel developers, and project maintainers

------------------------------------------------------------------------

## 1. Purpose

Add a first-party analytics capability to the Montreal UBF website. The
system should measure public-page activity, Bible-study document views
and downloads, approximate visitor geography, and aggregate usage
trends. Analytics should be available through a protected administration
dashboard and should use the existing Laravel/MySQL application wherever
practical.

This document is a starting specification, not a claim that the feature
has already been implemented. Review the existing codebase and
conventions before proposing or changing files, migrations, routes,
models, middleware, controllers, or UI.

## 2. Existing project context

Known project stack and conventions:

-   Laravel 13
-   PHP (use the version required by the Laravel 13 project)
-   MySQL
-   Tailwind CSS v4
-   Locales: `en_CA` and `fr_CA`
-   Existing site: Montreal UBF
-   Existing Bible-study data model includes:
    -   `bible_books`
    -   `study_series`
    -   `bible_studies`
    -   `study_attachments`
-   `study_attachments` stores documents associated with Bible studies,
    including PDF and DOCX files.
-   The administration area already manages website content and should
    receive an Analytics section.
-   The site uses a dark-mode visual design in several administration
    interfaces.

Do not assume details not listed here. Inspect the repository to
establish actual route names, authentication/authorization patterns,
storage configuration, naming conventions, localization approach, and
current schema before implementation.

## 3. Goals and capabilities

### 3.1 Page analytics

Track public website page requests, including:

-   Page path or canonical URL
-   Page title, where available
-   Timestamp
-   Referrer domain or suitably minimized referrer
-   Visitor/session identifier
-   Authenticated user ID, only where appropriate and permitted
-   Approximate country, region/province, and city
-   Browser family and operating system family
-   Device category (desktop, tablet, mobile)
-   Optional campaign parameters, if required

Provide reporting for:

-   Page views over time
-   Approximate unique visitors
-   Most-viewed pages
-   Referrer sources
-   Country, region, and city summaries
-   Browser, operating system, and device breakdowns

Define "unique visitor" carefully. Prefer a first-party, consent-aware
pseudonymous visitor/session identifier. Do not treat IP address alone
as a reliable person identifier. Explain the effect of cookie consent,
session expiry, and identifier resets in the dashboard or documentation.

### 3.2 Document analytics

Integrate with the existing `study_attachments` records and
document-delivery workflow.

Track distinct event types:

-   `view`: a document is opened for inline viewing, such as a PDF
    served with an inline content disposition.
-   `download`: a document is requested as a download, such as a PDF or
    DOCX served with an attachment content disposition.

Report by document and associated Bible study:

-   Total views
-   Total downloads
-   Views/downloads over time
-   Most-viewed and most-downloaded documents
-   Country/region/city aggregates, subject to privacy thresholds
-   Anonymous versus authenticated activity only where permitted

Important distinctions:

-   A request to an inline PDF route proves that the file was
    requested/opened, not that a human read it.
-   A download response proves that the application initiated delivery,
    not that the visitor successfully opened or read the downloaded
    file.
-   If actual reading engagement is needed, consider a PDF viewer with
    client-side page/visibility events. Treat those as estimates,
    document their limitations, and avoid invasive tracking.
-   Do not count repeated browser range requests for one PDF as multiple
    document views. Design event deduplication for range requests,
    refreshes, and retries.
-   Avoid exposing permanent public storage URLs if reliable event
    logging and access control are required. Use authorized Laravel
    delivery routes and the configured storage disk.
-   Preserve existing attachment permissions and access rules. Never
    make private files public merely to enable analytics.

### 3.3 Approximate IP geolocation

Evaluate MaxMind GeoLite2 City as a possible source for approximate
location:

-   Country
-   Region/province/state
-   City
-   Approximate latitude/longitude, only if genuinely needed
-   Accuracy radius, when supplied

Official reference:
https://dev.maxmind.com/geoip/geolite2-free-geolocation-data/

Geolocation is approximate. VPNs, proxies, mobile carriers, corporate
gateways, and ISP routing can produce incorrect or broad locations.
Never describe city-level IP results as a person's exact physical
location.

Plan for database updates, licensing/attribution requirements, lookup
failures, private/reserved IP addresses, IPv4/IPv6, proxy handling, and
caching. Do not blindly trust forwarded IP headers; only use proxy
headers from explicitly trusted proxies configured in Laravel.

Do not call an external geolocation API on every page request if a
locally updated database can meet the requirement. Consider queued
enrichment or cached lookups to limit request latency.

### 3.4 Administration dashboard

Add a protected **Analytics** area to the existing administration
navigation.

Suggested sections:

1.  Overview
2.  Page Analytics
3.  Document Analytics
4.  Visitor Locations
5.  Devices & Browsers
6.  Reports

Suggested dashboard filters:

-   Date range (today, 7 days, 30 days, 90 days, custom)
-   Page or content type
-   Country/region/city
-   Document or Bible study
-   Event type (view/download)

Suggested overview metrics:

-   Page views
-   Approximate unique visitors
-   Document views
-   Document downloads
-   Countries represented

Suggested visualizations and tables:

-   Page views over time
-   Document views/downloads over time
-   Top pages
-   Top Bible studies and attachments
-   Visitors by country and region
-   Devices and browsers
-   Referrer sources

All sample figures in design mockups must be clearly marked as
illustrative. Do not present mock data as live site analytics.

Use the site's existing design system, responsive behavior, dark-mode
conventions, and `en_CA` / `fr_CA` localization. Do not introduce a new
UI framework without a reason.

### 3.5 Reports and exports

Consider:

-   CSV export for filtered page and document event reports
-   Date-range summaries
-   Monthly reports

Exports must follow the same authorization and privacy rules as the
dashboard. Avoid exporting raw IP addresses by default.

## 4. Proposed data model

Treat the following as a conceptual starting point. Inspect the current
schema and recommend adjustments before creating migrations.

### 4.1 `analytics_visits`

Possible fields:

``` text
id
visitor_id                 nullable, pseudonymous first-party identifier
session_id                 nullable
user_id                    nullable, foreign key if appropriate
location_id                nullable
path                       normalized request path
page_title                 nullable
referrer_domain            nullable
browser                    nullable
operating_system           nullable
device_type                nullable
occurred_at                timestamp
created_at
updated_at
```

Consider whether full query strings are necessary. Avoid storing
sensitive query parameters, tokens, email addresses, or other personal
information in URLs. Normalize paths and strip tracking parameters that
are not required.

### 4.2 `analytics_document_events`

Possible fields:

``` text
id
document_id                foreign key to study_attachments, if stable
study_id                   nullable, if useful for reporting
visitor_id                 nullable
session_id                 nullable
user_id                    nullable
location_id                nullable
event_type                 enum/string: view or download
occurred_at                timestamp
created_at
updated_at
```

Prefer foreign keys and indexes that match the real existing model.
Decide whether the document title/path should be snapshotted for
historical reporting if attachments can be renamed or deleted. Do not
store file contents or duplicate sensitive document data.

### 4.3 `analytics_locations`

Possible fields:

``` text
id
ip_hash                    nullable, keyed HMAC rather than plain unsalted hash
country_code               nullable
country_name               nullable
region                     nullable
city                       nullable
latitude                   nullable
longitude                  nullable
accuracy_radius            nullable
created_at
updated_at
```

The exact relationship between visits/events and locations needs design
review. If location records are keyed by an IP-derived value, use a
keyed HMAC with a rotatable secret rather than a plain hash. Consider
storing only the derived location on events and discarding the raw IP
immediately after lookup.

Do not store raw IP addresses by default unless a documented, necessary
operational or security requirement justifies it. If raw IP retention is
required, define strict access controls, encryption where appropriate,
and a short retention period.

### 4.4 Indexing and retention

Recommend indexes for common reporting filters, for example:

-   `occurred_at`
-   `path, occurred_at`
-   `document_id, occurred_at`
-   `event_type, occurred_at`
-   `location_id, occurred_at`
-   `user_id, occurred_at`, if retained

Choose indexes after reviewing expected data volume and query patterns.
Analytics tables can grow quickly. Include a configurable
retention/anonymization policy and scheduled cleanup job. Consider
monthly rollups or aggregate tables if event-level queries become
expensive.

## 5. Laravel architecture

Review the application before selecting exact implementation points. A
likely design includes:

-   Middleware or a dedicated tracking service for eligible public page
    requests.
-   A dedicated service class responsible for deciding whether a request
    should be tracked.
-   A geolocation service that resolves and caches approximate location.
-   Dedicated document delivery controller/actions that record
    views/downloads.
-   Queued jobs for non-critical enrichment or aggregation where
    appropriate.
-   Policies/gates protecting analytics pages and exports.
-   Form requests or validated query objects for dashboard filters.
-   Query/service classes for analytics aggregation.
-   Scheduled commands for retention, GeoLite2 database updates, and
    optional rollups.

Do not perform slow geolocation, large database operations, or external
network calls synchronously on every page request. Consider queueing
analytics writes or enrichment, but ensure event loss and queue failure
behavior are understood.

### 5.1 Page tracking exclusions

Do not record:

-   Admin/dashboard routes
-   Login, registration, password reset, or other authentication
    endpoints
-   API requests unless explicitly required
-   Health checks
-   Static assets (CSS, JavaScript, images, fonts)
-   Known bots and crawlers, with a documented detection strategy
-   Requests that fail the agreed status-code or consent rules

Avoid tracking the same page request more than once. Decide how
redirects, cached pages, Livewire/AJAX navigation, and client-side
navigation should be handled.

### 5.2 Document event reliability

Use a single authoritative application route/service for document
delivery where feasible. Record a view/download event at a carefully
chosen point in the delivery process. Handle:

-   Authorization failures
-   Missing files
-   Partial/range requests
-   Retries and refreshes
-   Duplicate event suppression
-   Streaming responses and large files

Define exactly what counts as a view and download in product
documentation and reports.

## 6. Privacy, security, and compliance

The site operates in Quebec and Canada. Review applicable privacy
obligations before deployment, including Quebec's private-sector privacy
law as amended by Law 25 and applicable federal requirements. This
specification is not legal advice; obtain an appropriate privacy/legal
review for the site's circumstances.

Design principles:

-   Publish a clear privacy notice describing analytics,
    cookies/identifiers, geolocation inference, purposes, retention, and
    contact information.
-   Determine whether consent is required for each tracking technology
    and configure consent before non-essential tracking where required.
-   Collect the minimum data necessary.
-   Prefer aggregated geography and pseudonymous identifiers.
-   Do not infer or record sensitive traits.
-   Do not attempt to identify a visitor's real-world identity from an
    IP address.
-   Restrict analytics access to authorized administrators.
-   Log administrative access to sensitive analytics/export functions
    where appropriate.
-   Protect exports and prevent unauthorized bulk extraction.
-   Set retention periods and automatically delete or anonymize expired
    records.
-   Secure secrets and GeoLite2 credentials/database files; never commit
    secrets to source control.
-   Ensure geolocation and analytics failures do not break normal page
    delivery.
-   Document the use of third-party services, if any.

## 7. Technology choices to evaluate

### First-party Laravel implementation

Best fit if the priority is ownership of data, integration with Bible
studies and attachments, and custom reporting in the admin area.

### Google Analytics 4

Can complement first-party analytics for broader marketing/acquisition
analysis, but data is not stored in the site's MySQL database by
default. City-level reporting and privacy behavior are subject to
Google's processing and privacy controls.

### Spatie Laravel Analytics

Reference: https://github.com/spatie/laravel-analytics

This package retrieves Google Analytics data for use in Laravel. It is
not a replacement for first-party document event tracking and does not
itself create the proposed MySQL event history.

### MaxMind GeoLite2

Reference: https://dev.maxmind.com/geoip/geolite2-free-geolocation-data/

Potential local IP geolocation database. Verify current terms, update
process, accuracy, and operational requirements before adopting.

## 8. Recommended delivery phases

### Phase 0 --- Repository and design review

-   Inspect Laravel version, PHP version, authentication,
    roles/permissions, route groups, storage, queues, scheduler, current
    schema, and admin UI.
-   Identify how `study_attachments` currently stores and serves files.
-   Produce an implementation plan that matches existing conventions.
-   Flag unresolved privacy and consent decisions.

### Phase 1 --- Tracking foundation

-   Create migrations and models.
-   Implement request eligibility rules.
-   Implement privacy-aware visitor/session identifiers.
-   Implement location lookup/cache.
-   Add tests for exclusions, privacy rules, and failure handling.

### Phase 2 --- Page analytics

-   Track eligible public page views.
-   Add aggregation queries and date filters.
-   Add top-pages and time-series reporting.

### Phase 3 --- Document analytics

-   Integrate with `study_attachments`.
-   Track inline views and downloads distinctly.
-   Prevent range requests and retries from inflating counts.
-   Add per-document and per-study reports.

### Phase 4 --- Administration dashboard

-   Add Analytics navigation and authorization.
-   Implement overview, page, document, location, and device reports.
-   Localize all labels in Canadian English and Canadian French.
-   Ensure responsive and dark-mode compatibility.

### Phase 5 --- Operations and reports

-   Add CSV exports.
-   Add retention/anonymization commands.
-   Add GeoLite2 update process if adopted.
-   Add monitoring for queue failures and analytics errors.
-   Review performance and add rollups if required.

## 9. Acceptance criteria

The implementation should not be considered complete until:

1.  Eligible public page views are recorded once according to the agreed
    definition.
2.  Admin, API, static asset, health-check, and excluded bot traffic is
    not counted as normal public page traffic.
3.  Page reports support date filtering and show top pages.
4.  Document views and downloads are recorded as separate event types.
5.  Document events link to the correct `study_attachments` record and,
    where useful, its Bible study.
6.  PDF range requests and retries do not inflate view counts
    materially.
7.  Location reports show approximate country/region/city with clear
    accuracy caveats.
8.  Unknown/private IPs and geolocation failures are handled safely.
9.  Dashboard and exports are restricted to authorized users.
10. Privacy notice, consent behavior, retention, and data minimization
    are documented and reviewed.
11. English and French interfaces are available using the site's
    localization conventions.
12. Analytics failures do not prevent normal site browsing or document
    delivery.
13. Tests cover tracking, authorization, document delivery,
    deduplication, retention, and localization.
14. Queries perform acceptably with realistic event volumes.

## 10. Decisions to confirm before implementation

Use these as proposed defaults, not as settled requirements:

  -----------------------------------------------------------------------
  Decision                            Proposed starting point
  ----------------------------------- -----------------------------------
  Tracking scope                      Comprehensive: pages, documents,
                                      geography, devices, browsers,
                                      referrers

  Visitor identification              Pseudonymous/anonymous by default;
                                      associate authenticated user only
                                      if justified, disclosed, and
                                      permitted

  Storage                             First-party MySQL

  Geolocation                         MaxMind GeoLite2 City, subject to
                                      evaluation

  Raw IP retention                    Do not retain by default

  Dashboard                           Existing admin area, Tailwind CSS
                                      v4, dark-mode compatible

  Languages                           `en_CA` and `fr_CA`

  Exports                             CSV, restricted to authorized
                                      administrators

  Retention                           Set after privacy review; implement
                                      configurable automated cleanup
  -----------------------------------------------------------------------

## 11. Instructions for Claude AI

When working on this project:

1.  Read this file and inspect the actual repository before proposing
    code changes.
2.  Treat this document as requirements context, not proof that any
    feature or table already exists.
3.  Do not assume route names, model fields, middleware, roles, or
    storage paths. Verify them in the codebase.
4.  First return a concise repository assessment, architecture proposal,
    list of files to create/change, migration design, and any questions
    that block safe implementation.
5.  Identify privacy, consent, security, and performance implications
    before implementation.
6.  Prefer small, testable implementation steps. Do not rewrite
    unrelated parts of the application.
7.  Follow existing project coding style, naming conventions,
    authorization, localization, and UI patterns.
8.  Provide migrations, models, services, controllers, routes,
    views/components, translations, tests, and operational instructions
    as appropriate.
9.  Do not claim tests or commands passed unless they were actually run
    and their output was checked.
10. Keep this specification updated when implementation decisions
    materially change.

**Suggested first prompt to Claude:**

> Read `ANALYTICS_IMPLEMENTATION.md` and inspect the existing Montreal
> UBF Laravel 13 repository. Do not start coding yet. Assess the current
> architecture, especially authentication/authorization, admin
> navigation, `study_attachments`, document storage and delivery,
> queues, scheduler, localization, and database conventions. Then
> propose a concrete implementation plan that fits the codebase.
> Identify privacy/consent decisions and any questions that must be
> answered before migrations or tracking are implemented.

------------------------------------------------------------------------

## 12. Implementation decisions (November 2026)

The sections above are the original specification. This section records
what was built and where it departs from the proposal.

### Decisions confirmed by the site owner

| Decision | Implemented as |
|---|---|
| Visitor identification | Cookieless. A 16-hex-character key, an HMAC of IP address and user agent with a random salt made each Montreal day; yesterday's salt is deleted, so keys can't be linked across days. "Visitors" are reported as **visitor-days** (each day's unique visitors added up) with a daily average. |
| Access | Admin and Elder (`canManageRoles()`), through the `view-analytics` gate and a controller check. |
| Database | MySQL in production, PostgreSQL locally, SQLite in tests: portable schema, dates stored as `Y-m-d` (`App\Casts\DateOnly`). No proxy, so `REMOTE_ADDR` is used and forwarded headers are not trusted. |
| Geolocation | MaxMind GeoLite2 City, read locally with `geoip2/geoip2`; updated weekly by `analytics:update-geoip`. Attribution in the privacy policy and on the Visitor Locations section. |
| Document events | A PDF opened in a tab and a DOCX saved both count as a **download** (`event_type = download`). The `views` counter on study cards keeps its label and follows the same counting rules. |
| Retention | Detailed rows hold the current month only. `analytics:close-month` (daily, 00:30 Montreal) summarizes each finished month into `analytics_months` and `analytics_monthly_stats`, then deletes its detailed rows (`ANALYTICS_KEEP_CLOSED_MONTHS`, default 0, can keep the last closed month as a backup). Monthly and Yearly Summary sections read the summaries. |

### Data model as built

- `analytics_locations`: country, region code and name, city. No IP address, no IP hash, no coordinates.
- `analytics_page_views` (instead of `analytics_visits`): page key (English and French routes count as one page), route, path without query string, subject id (study or event), locale, visitor key, other-site referrer domain, browser / OS / device families, signed in or not, location.
- `analytics_document_events`: attachment and study (null on delete) plus a copy of the file name, language, type, format and a study label (e.g. "Jn 1:1-18"); visitor key, role of a signed-in viewer, signed in or not, referrer domain, browser / OS / device, location. No user id.
- `analytics_months` / `analytics_monthly_stats`: a closed month's totals and its breakdowns (dimension, item, label, total, visitors).

### What is counted

- **Pages**: only the routes listed in `config/analytics.php` (`pages`), on GET requests answered 200 with HTML, in two steps. `TrackPageView` adds a small script before `</body>` holding an encrypted one-time token (`AnalyticsRecorder::pendingView`); once the page has loaded and stayed visible `confirm_seconds` (3) seconds, the script posts the token to `POST /analytics/view` (`PageViewSignalController`), and `AnalyticsRecorder::confirmView` writes the row if the token is genuine, from the same visitor, at least 3 seconds and at most `confirm_within_minutes` old, and not used before.
- **Downloads**: `/documents/{attachment}`, after the access check passed and the file was found, and only if the same visitor had a counted page view that day (`downloads_need_page_view`). The same visitor getting the same file within 30 minutes counts once; HEAD requests and Range requests not starting at byte 0 don't count.
- **Not counted**: Admin and Elder, bots and scripts (user agent pattern in `config/analytics.php`), requests without a real browser's headers (`Accept-Language`; `Sec-Fetch-Mode` from recent Chrome and Firefox), visits from data-centre networks (`hosting_networks`, looked up in the GeoLite2 ASN database), prefetches, browsers sending Global Privacy Control, the dashboard, login and every unlisted route. For downloads, GPC or analytics turned off skip the analytics row but the anonymous `views` counter still counts (without the page view check).
- Recording never breaks a page or a download: failures are only logged.

### Code map

- `config/analytics.php`, `config/cache.php` (`analytics` store, untouched by `/clear-all`)
- `app/Http/Middleware/TrackPageView.php`, `app/Http/Controllers/StudyAttachmentController.php`, `app/Http/Controllers/AnalyticsController.php`
- `app/Support/Analytics/`: `TrackingEligibility`, `VisitorKey`, `ClientIp`, `UserAgentParser`, `GeoLocator` / `MaxMindGeoLocator` / `GeoLocation`, `LocationResolver`, `AnalyticsRecorder`, `AnalyticsFilters`, `AnalyticsReport`, `MonthlySummary`, `SummaryReport`
- `app/Console/Commands/CloseAnalyticsMonth.php`, `app/Console/Commands/UpdateGeoIpDatabase.php`, `routes/console.php`
- `resources/views/pages/dashboards/analytics.blade.php` and `resources/views/pages/dashboards/analytics/`
- `lang/{en_CA,fr_CA}/dashboard/analytics/index.php`; privacy policy in `lang/{en_CA,fr_CA}/home/index.php`
- Tests in `tests/Feature/Analytics/` and `tests/Unit/Analytics/`

### Exports

`/analytics/export` and `/analytique/exporter` download the section shown as CSV (UTF-8 with BOM; `;`
separator in French for Excel). Totals only: no visitor keys or addresses. Limited to Admin and Elder,
20 a minute, and logged with the user id.

### Still open

- A Law 25 / privacy review of the policy wording before going live.
- Rollups were not needed beyond the monthly summaries at this site's volume.
