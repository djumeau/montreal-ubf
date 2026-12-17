# Features - Import Next Week's calendar events

**Status:** built and tested with sample data on the `feature/import-calendar-events` branch (2026-12-17). Left to do: connect Google (A) and deploy (G), see [Build order](#build-order).

| | |
|---|---|
| Label | **Import Calendar Events** (French: **Importer du calendrier**) |
| Icon | `fa-solid fa-calendar-plus` (already in the site's Font Awesome) |
| Where | Dashboard → **Manage Schedule**, in the toolbar, beside the Copy button |
| Who | Elders and Administrators only (`canManageRoles()`), like the rest of the page **(confirmed)** |
| Source | [The ministry's Google Calendar](https://calendar.google.com/calendar/embed?src=1c3fa7ef7440c38e0a64210800721b399583e7a6cd27f16d11a7c037ac0f03e9%40group.calendar.google.com&ctz=America%2FToronto) (read only: the site never changes it) |

A manager clicks the button, sees next week's events from Google Calendar, and adds the ones they want with **+**. Each added event is a normal event of the site, edited afterwards in the Event modal.

## Before building

### The website cannot read the calendar yet

The calendar is private. Without a Google login, its embed page asks to sign in (401) and its public iCal address does not exist (404).

| Option | Verdict |
|---|---|
| **Service account** (a Google "robot" user the calendar is shared with) | **Recommended.** The calendar stays private, and Google expands repeating events into one entry per date |
| Make the calendar public | No. Its entries hold Zoom links with their passcodes, and anyone could read them |
| Secret iCal address | Possible, but the site would have to work out repeating events itself, which takes a new Composer package |

Setup, once:

1. In [Google Cloud Console](https://console.cloud.google.com), create a project and enable the **Google Calendar API**.
2. In **IAM & Admin → Service Accounts**, create a **service account** (no role needed), then in its **Keys** tab a **JSON key**. Keep the key out of Git, email and chat; if it leaks, delete it there and create another.
3. Someone who can manage the calendar's sharing adds the service account's email address, with **See all event details**. Read access to the calendar is not enough to do this. In Google Calendar on a computer: **⋮ → Settings and sharing**, then the section for sharing with specific people.
4. Upload the key to `storage/app/private/google/calendar.json` (already ignored by Git), and add to `.env`:

```
GOOGLE_CALENDAR_ID=1c3fa7ef7440c38e0a64210800721b399583e7a6cd27f16d11a7c037ac0f03e9@group.calendar.google.com
GOOGLE_CALENDAR_CREDENTIALS=google/calendar.json
```

5. On the live site, log in and visit `/clear-all`.

If a new calendar is created for another year, share it with the same service account and change `GOOGLE_CALENDAR_ID`.

### Choices

Confirmed on 2026-12-17: the feature is for Elders and Administrators only, and all-day events start at 9:00 AM and can be changed afterwards. The others were built as proposed.

| Question | Choice |
|---|---|
| Who sees an event once it is added? | A **Visible to** select at the top of the modal, starting on **Elder**. The calendar also holds internal meetings, and the site's usual default (Guest) would publish them at once |
| What does the trash can do? | It shows on events already imported, and removes them from the **website** only, after a confirmation. Rows not wanted are simply left alone |
| What is "next week"? | The Sunday to Saturday after today. Arrows in the modal move to another week |
| Are descriptions imported? | No. They mostly hold Zoom links and passcodes, and the event page shows its description to everyone allowed to see the event |
| What time does an all-day event get? | 9:00 AM with an **Added at 9:00 AM: set the time afterwards** note, because the site needs a start time. The date and times are changed in the Event modal, like any other event's **(confirmed)** |

---

## Step 1. UX updates on Manage Schedule

### 1a. The button

One new button in the toolbar, after Copy. Icon only on phones, with its name for screen readers.

```
┌───────────────────────────────────────────────────────────────────────────────┐
│ Manage Schedule                                                               │
│                                                                               │
│ [<] [ 13 – 19 December 2026 ] [>]  [↺] [⧉] [📅+ Import Calendar Events]       │
│                                                              [ Week | List ]  │
└───────────────────────────────────────────────────────────────────────────────┘
```

### 1b. The modal

It opens at once with a spinner, then lists the week, grouped by day.

```
┌───────────────────────────────────────────────────────────────────────┐
│ 📅+ Import Calendar Events                                        [X] │
├───────────────────────────────────────────────────────────────────────┤
│ [<]  20 – 26 December 2026  [>]  [⟳]        Visible to: [ Elder  v ]  │
│                                                                       │
│ SUNDAY, DECEMBER 20                                                   │
│   All day            Christmas Celebration                      [ + ] │
│                      Added at 9:00 AM: set the time afterwards.       │
│   11:00 AM – 1:00 PM Sunday Worship Service                  ⚠  [ + ] │
│                      ⚠ Same time as: Sunday service (11:00 – 12:30)   │
│                                                                       │
│ MONDAY, DECEMBER 21                                                   │
│   7:30 – 8:30 PM     Evening prayer meeting · Zoom    ✓ Added   [ 🗑 ] │
│                                                                       │
│ SATURDAY, DECEMBER 26                                                 │
│   5:30 – 6:30 PM     Weekly Bible Study · Zoom                  [ + ] │
├───────────────────────────────────────────────────────────────────────┤
│ Once added, click on an event in the schedule to edit it.    [ Close ]│
└───────────────────────────────────────────────────────────────────────┘
```

### 1c. What each row shows

| State | Icon | Button |
|---|---|---|
| Not on the site | none | **+** (blue) |
| **Conflict** | `fa-triangle-exclamation` (amber), with the events it conflicts with written under the title | **+**, still allowed |
| Being added or removed | spinner | disabled |
| Already imported | `fa-check` (green), "Added" | **trash can** (red): asks "Remove from the website?" first, in the row |
| Failed | message in red under the row | same button, to try again |

- A conflict is an event of the site at an overlapping time, using the same rule as the warning shown today after saving an event. For an all-day event, it is any event that day.
- It warns and does not block: two groups can meet at the same time. It also catches events already typed by hand or copied with the Copy button.
- The whole modal can also say "No events this week", or "Google Calendar could not be reached" with a **Try again** button.

### 1d. Editing afterwards

Closing the modal after a change reloads Manage Schedule on the imported week. Clicking an event there opens the usual Event modal: titles, type, Bible study, leader, colour, who can see it, files and description.

---

## Step 2. Components

| Component | New? | Role |
|---|---|---|
| `resources/views/pages/dashboards/manage-schedule/import-modal.blade.php` (`<x-manage-schedule::import-modal />`) | **New** | The modal and its rows. The `manage-schedule` component folder is already registered |
| `importCalendar` in `resources/js/app.js` (`Alpine.data`) | **New** | The modal's data and requests, like `richText` |
| `study-schedule::filter-panel` | Changed | The button, shown only with `manage`. It sends the `open-import` browser event |
| `manage-schedule.blade.php` | Changed | Includes the modal, beside the files and text modals |
| `lang/en_CA` and `lang/fr_CA`, `dashboard/manage-study-schedule/index.php` | Changed | Wording in both languages |

No new Blade class and no new npm package. The rows are an Alpine `x-for` inside the modal, because the list arrives after the page has loaded. Buttons keep the site's white border.

---

## Step 3. Middleware, classes and controllers

### Middleware: none to create

| Existing middleware | What it does here |
|---|---|
| `web` (session, CSRF, `SetLocale`) | Protects the requests, and returns dates and messages in the user's language |
| `auth` | Signed-in users only |
| `throttle:60,1` | Limits requests to 60 a minute, on the three new routes |

Each controller method also checks `canManageRoles()`, like `ScheduleController`.

One small change in `bootstrap/app.php`: add `manage-schedule/google-calendar*` to `shouldRenderJsonWhen`, so these routes answer errors in JSON, expired sessions included, like `api/*`. The other routes redirect to a page.

### Controller: one new

`app/Http/Controllers/CalendarImportController.php`

| Method | Route | Name | Role |
|---|---|---|---|
| `index` | `GET /manage-schedule/google-calendar?date=2026-12-20` | `calendar-import.index` | List the week |
| `store` | `POST /manage-schedule/google-calendar` | `calendar-import.store` | Add one event (**+**) |
| `destroy` | `DELETE /manage-schedule/google-calendar/{event}` | `calendar-import.destroy` | Remove one imported event (trash can) |

### Classes

| Class | New? | Role |
|---|---|---|
| `app/Support/GoogleCalendar/GoogleCalendarClient.php` | **New** | Gets an access token from the service account key, then one week of events, with Laravel's `Http`. No Composer package, so no `vendor/` upload |
| `app/Support/GoogleCalendar/CalendarEventMapper.php` | **New** | Turns a Google entry into the site's event fields (table below) |
| `app/Support/GoogleCalendar/CalendarWeek.php` | **New** | Builds the modal's rows: Google's events, with what is already added and what conflicts |
| `app/Support/GoogleCalendar/GoogleCalendarException.php` | **New** | Google can't be reached, or isn't set up yet |
| `app/Models/Event.php` | Changed | `google_event_id` in `$fillable` |
| `ScheduleController::copyWeek` | Changed | Leaves `google_event_id` out of the copies: it must be unique |
| `config/services.php` | Changed | `google_calendar`: calendar ID and key path |

### Database: one column

`google_event_id` on `events`: text, empty for events made by hand, **unique**. Google gives each date of a repeating event its own ID, so the same date cannot be added twice, even with a double click or by two managers at once.

### From Google to the site

| Google | Site | Rule |
|---|---|---|
| `id` | `google_event_id` | As is |
| `summary` | `title_en` | Trimmed, 80 characters at most. `title_fr` stays empty, and the site then shows the English title |
| `start`, `end` | `start_date`, `end_date`, `has_end_date` | Converted to Montreal time. All day: 9:00 AM without an end time; over several days, until 5:00 PM on the last day (Google's end date is the day after) |
| `summary`, `location` | `category` | "Worship Service" → Sunday service; "Bible Study" → group Bible study, online for Zoom, else in person; anything else → Event |
| `location` | `location` | As is. When it only says "Zoom", the Zoom link found in the description, which the site shows as "Via Zoom" |
| `description` | not imported | Only read to find the Zoom link |
| (the modal's select) | `minimum_profile` | Elder unless changed |
| | `recurring` | No: each week is imported from Google, so Copy must not copy it too |

---

## Step 4. How the asynchronous communication works

"Asynchronous" means that the browser talks to the server in the background with `fetch()`: the page stays in place and only the modal changes. Manage Inquiries already does this to mark a message as read.

The browser never talks to Google. It asks the website, and the website asks Google, so the key stays on the server.

```
 Browser (Alpine)               Website (Laravel)                  Google Calendar
       │                               │                                  │
 click "Import Calendar Events"        │                                  │
 modal opens, spinner                  │                                  │
       │── GET ?date=2026-12-20 ──────>│                                  │
       │                               │── sign in with the key ─────────>│
       │                               │<───────────── access token ──────│
       │                               │── events of that week ──────────>│
       │                               │<───────────── events (JSON) ─────│
       │                               │ compare with the site's events   │
       │<────────── rows (JSON) ───────│                                  │
 rows appear                           │                                  │
       │                               │                                  │
 click +  (button disabled, spinner)   │                                  │
       │── POST google_event_id ──────>│                                  │
       │                               │ find the event, save it          │
       │<── updated rows (JSON) ───────│                                  │
 row shows "Added" and the trash can   │                                  │
       │                               │                                  │
 close: page reloads on that week      │                                  │
```

### 1. Listing the week

`index` answers with one object per row:

```json
{
  "week": { "start": "2026-12-20", "previous": "2026-12-13", "next": "2026-12-27", "label": "20 – 26 December 2026" },
  "rows": [
    {
      "google_event_id": "abc123_20261220T160000Z",
      "title": "Sunday Worship Service",
      "day": "Sunday, December 20th, 2026",
      "time": "11:00 AM – 1:00 PM",
      "all_day": false,
      "type": "Sunday worship service",
      "place": null,
      "conflicts": ["Sunday service (11:00 AM – 12:30 PM)"],
      "added": false,
      "destroy_url": null
    }
  ]
}
```

`added` decides the button: `false` shows **+**, `true` shows the trash can. Zoom links are not sent to the browser.

Google's answer is kept in Laravel's cache for 10 minutes, so adding ten events does not ask Google ten times. The refresh button (⟳) asks again.

### 2. Adding and removing

```js
// importCalendar in resources/js/app.js, shortened
async change(row, url, data) {
    if (this.busy !== null) return; // One event at a time: a second click does nothing
    this.busy = row.google_event_id;
    try {
        this.receive(await this.request(url, { ...data, date: this.week.start })); // The whole week again
        this.changedWeek = this.week.start; // Closing the modal reloads the page on that week
    } catch (error) {
        this.failed = { id: row.google_event_id, message: error.message }; // Shown under the row
    } finally {
        this.busy = null;
    }
}
```

- The browser sends only the Google event ID, the week and who can see the event. The server takes the title, times and place from Google's answer, not from the page.
- Each request handles one event, so a failure concerns one row and the others stay saved.
- Removing only accepts events that have a `google_event_id`. It does not delete events made by hand.

### 3. When something goes wrong

| Case | Server answer | What the manager sees |
|---|---|---|
| Google is slow or down (10 second limit), or the key or sharing is wrong | 502, details in `laravel.log` | "Google Calendar could not be reached" and **Try again** |
| Already added by someone else | 200, updated rows | The row shows "Added" |
| Removed from Google since the list was loaded | 404 | "No longer in Google Calendar", refresh the list |
| Not a manager | 403 | "Unauthorized" |
| Google isn't set up on this server | 502 | "Google Calendar isn't connected to the website yet" |
| Session expired | 401 or 419 | "Your session has expired, reload the page" |

Once imported, an event is **not kept in sync**: a later change in Google does not reach the site, and a change on the site does not reach Google.

---

## Build order

- [ ] A. Google access: service account, sharing, key, `.env`
- [x] B. `google_event_id` migration, `Event`, `copyWeek`
- [x] C. `GoogleCalendarClient`, `CalendarEventMapper`, `CalendarWeek`
- [x] D. `CalendarImportController`, routes, JSON errors
- [x] E. Button, modal, `importCalendar`, wording in English and French
- [x] F. Tests (`tests/Feature/CalendarImportTest.php`), with Google's answers faked (`Http::fake`): access, week limits, Montreal time, all-day events, conflicts, adding twice, removing, copied weeks, Google down
- [ ] G. Deploy: Git, `public/build/` upload, key and `.env` on the server, migration (the `/run-migrations` route, uncommented for that deploy only), `/clear-all`. See [DEPLOYMENT.md](DEPLOYMENT.md)
