# JSON API: connecting a partner site

How a partner site, such as `www.university-bible-fellowship.ca` (Laravel 13), shows this site's **events** and **prayer topics**, and a card linking to it with its **name and image**.

- Base URL: `https://montreal.university-bible-fellowship.ca/api`
- Format: JSON, both languages in every item (`en` and `fr`), so the partner site picks the one it shows.
- No cookies, no session. Limited to **60 requests per minute** per caller.

> This document never contains a token. A token is created only by an **Administrator** of this site, on the dashboard's **API Access** page, and is shown only once.

---

## 1. Endpoints

### `GET /api/events`

Events of the public events page, soonest first (at most 100).

| Query | Effect |
|---|---|
| `?when=past` | Past events instead, most recent first |
| `?role=member` | With a token: ask for a lower role than the token allows (never a higher one) |

Without a token, a site receives what any visitor sees (**Guest**). With a token, it receives events up to the token's **highest role**.

Each event:

```json
{
  "id": 42,
  "category": "sunday_service",
  "min_role": "guest",
  "title": { "en": "Sunday Worship Service", "fr": "Culte du dimanche" },
  "description_html": { "en": "<p>…</p>", "fr": "<p>…</p>" },
  "post_event_summary_html": { "en": null, "fr": null },
  "start": "2026-12-13T11:00:00-05:00",
  "end": null,
  "recurring": true,
  "online": false,
  "location": "Montreal UBF, 2627 rue Ryde, Montréal, QC",
  "website_url": null,
  "images": { "desktop": "https://…", "mobile": "https://…", "square": "https://…" },
  "url": { "en": "https://…/events/42", "fr": "https://…/evenements/42" },
  "updated_at": "2026-12-01T09:30:00-05:00"
}
```

- `start` / `end` are Montréal times with their offset (`-05:00` in winter, `-04:00` in summer).
- `description_html` is already cleaned on this site (allow-listed tags only), so it can be output as HTML.
- An event's contact email and Zoom link are **never** sent: an online event has `"online": true` and `"location": null`. Link to `url` for details.

### `GET /api/prayer-topics`

Prayer topics in the order set on Manage Prayer Topics, each with its subtopics.

**Only public (Guest) topics are ever sent, whatever the token.** Topics for the User role and above stay within the church ministry.

```json
{
  "id": 5,
  "category": "local",
  "min_role": "guest",
  "topic": { "en": "Grow as a loving community. (Ephesians 4:15)", "fr": "Grandissons en tant que communauté aimante. (Éphésiens 4.15)" },
  "answered": false,
  "url": null,
  "image": null,
  "subtopics": [],
  "updated_at": "2026-11-24T12:47:54-05:00"
}
```

### `GET /api/site`

The site itself, for a card or a link on the partner site. Public, and the same whatever the token.

```json
{
  "name": { "en": "Montreal UBF", "fr": "CBU Montréal" },
  "description": { "en": "A Christian community of students and families in Montreal…", "fr": "Une communauté chrétienne d'étudiants et de familles à Montréal…" },
  "url": { "en": "https://…/en", "fr": "https://…" },
  "image": { "url": "https://…/share-image.jpg?v=1765700000", "width": 1200, "height": 630 }
}
```

- `data` is a single object here, not a list.
- `description` is the one written on **Manage Home Page → Search and Link Previews**, else the site's own text.
- `image` is the slide chosen with **Use for link previews** on **Manage Home Page → Image Library**: the same picture Facebook and WhatsApp show. When none is chosen, it is the church photo.
- The end of the image address (`?v=…`) changes when the picture does, so browsers fetch the new one. Use the address as received rather than copying it into a page.
- `width` and `height` can be `null` if the image can't be measured.

### Every endpoint

The items above are in `"data"`. Each endpoint also returns `"meta": { "role": "guest" }`: the role the answer was made for.

### Responses

| Status | Meaning |
|---|---|
| `200` | OK |
| `401` | The token is invalid: mistyped, replaced or revoked. A bad token is refused rather than answered as Guest, so the problem gets noticed. |
| `429` | Too many requests: cache on the partner site (see below) |

---

## 2. Do you need a token?

| The partner site shows | Token |
|---|---|
| Public events, prayer topics and the site's card only | **No.** Call the API without one. |
| Events reserved for members (or another role) | **Yes**, and only from the partner site's **server**. |

**Never put a token in browser JavaScript, a Blade view, or Git.** Anyone can read a page's JavaScript, so they could copy the token and receive members-only events. Without a token, the API can also be called directly from the browser: it allows any origin (CORS).

### Getting a token (Administrators of this site only)

1. Sign in as an **Administrator** and open **Dashboard → API Access** (`/api-access`, or `/acces-api` in French). The page and the form refuse anyone else, Elders included.
2. Enter a name for the partner site (e.g. `www site`) and the **lowest highest-role it needs**: Guest if it only shows public content.
3. Click **Create the token**. The token is shown **once**: copy it straight into the partner site's `.env` (step 3 below). It is not kept in the session, and only its hash is stored, so nobody can display it again.
4. If a token is lost or exposed, create it again under the **same name**: the old one stops working at once. **Revoke** cuts a site off completely.

The page also shows when each token was last used.

---

## 3. Laravel 13 integration (partner site)

### `.env`

```dotenv
MONTREAL_UBF_API_URL=https://montreal.university-bible-fellowship.ca/api
# Only if the site needs more than public content; leave empty otherwise.
MONTREAL_UBF_API_TOKEN=
```

Paste the token from the API Access page after `MONTREAL_UBF_API_TOKEN=`. The production `.env` is edited on the server (cPanel File Manager), never committed.

### `config/services.php`

```php
'montreal_ubf' => [
    'url' => env('MONTREAL_UBF_API_URL', 'https://montreal.university-bible-fellowship.ca/api'),
    'token' => env('MONTREAL_UBF_API_TOKEN'),
    'cache_minutes' => 15,
],
```

Run `php artisan config:clear` (or your `/clear-all` route) after changing `.env`.

### `app/Services/MontrealUbfFeed.php`

```php
<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Events, prayer topics and the site's card from the Montréal UBF site's JSON API, cached so the partner site stays fast
 * and keeps showing the last good copy if the API is unreachable.
 */
class MontrealUbfFeed
{
    public function events(bool $past = false): array
    {
        return $this->get('events', $past ? ['when' => 'past'] : []);
    }

    public function prayerTopics(): array
    {
        return $this->get('prayer-topics');
    }

    // Name, description, home page and image of the Montréal site; empty if it was never reached
    public function site(): array
    {
        return $this->get('site');
    }

    private function get(string $endpoint, array $query = []): array
    {
        $key = 'montreal-ubf:' . $endpoint . ':' . md5(serialize($query));

        return Cache::remember($key, now()->addMinutes(config('services.montreal_ubf.cache_minutes')), function () use ($endpoint, $query, $key) {
            try {
                $data = $this->client()->get($endpoint, $query)->throw()->json('data', []);
                Cache::forever($key . ':last-good', $data);

                return $data;
            } catch (Throwable $e) {
                // 401 = the token was replaced or revoked: create a new one on the API Access page
                Log::warning("Montréal UBF API ({$endpoint}) failed: " . $e->getMessage());

                return Cache::get($key . ':last-good', []);
            }
        });
    }

    private function client(): PendingRequest
    {
        $client = Http::baseUrl(config('services.montreal_ubf.url'))->acceptJson()->timeout(5)->retry(2, 200, throw: false);

        // Token only when configured: without it, public (Guest) content
        return filled(config('services.montreal_ubf.token'))
            ? $client->withToken(config('services.montreal_ubf.token'))
            : $client;
    }
}
```

### Controller and Blade

```php
use App\Services\MontrealUbfFeed;

public function index(MontrealUbfFeed $feed)
{
    return view('montreal.index', [
        'events' => $feed->events(),
        'prayerTopics' => $feed->prayerTopics(),
        'site' => $feed->site(),
    ]);
}
```

```blade
@php($lang = app()->getLocale() === 'fr_CA' ? 'fr' : 'en')

@if ($site)
    <a href="{{ $site['url'][$lang] }}">
        <img src="{{ $site['image']['url'] }}" alt="" width="{{ $site['image']['width'] }}" height="{{ $site['image']['height'] }}" loading="lazy">
        <h2>{{ $site['name'][$lang] }}</h2>
        <p>{{ $site['description'][$lang] }}</p>
    </a>
@endif

@foreach ($events as $event)
    <article>
        <img src="{{ $event['images']['square'] }}" alt="" width="120" height="120" loading="lazy">
        <h3><a href="{{ $event['url'][$lang] }}">{{ $event['title'][$lang] }}</a></h3>
        <p>{{ \Illuminate\Support\Carbon::parse($event['start'])->timezone('America/Toronto')->locale(app()->getLocale())->isoFormat('LLLL') }}</p>
        <p>{{ $event['online'] ? 'Online' : $event['location'] }}</p>
        {!! $event['description_html'][$lang] !!}
    </article>
@endforeach

@foreach ($prayerTopics as $topic)
    <li>
        {{ $topic['topic'][$lang] }}
        @if ($topic['subtopics'])
            <ul>
                @foreach ($topic['subtopics'] as $subtopic)
                    <li>{{ $subtopic['topic'][$lang] }}</li>
                @endforeach
            </ul>
        @endif
    </li>
@endforeach
```

Escape every text field with `{{ }}`. Only `description_html` and `post_event_summary_html` are meant to be output as HTML (`{!! !!}`).

---

## 4. Checklist

- [ ] Public content only? Leave `MONTREAL_UBF_API_TOKEN` empty: there's nothing to protect.
- [ ] A token, when needed, has the **lowest** role that works.
- [ ] The token is only in the partner server's `.env`: not in Git, JavaScript, views, logs or emails.
- [ ] Responses are cached (15 minutes is plenty); the last good copy is shown if the API is down.
- [ ] After replacing a token: update the partner `.env`, then clear its config cache.
- [ ] A partner site that's retired: **Revoke** it on the API Access page.

## Where this lives on the Montréal UBF site

- Routes: `routes/api.php`; controller: `app/Http/Controllers/Api/FeedController.php`
- Image of `/api/site` and of link previews: `HeroImages::siteImage()` in `app/Support/HeroImages.php`
- Role per token: `app/Http/Middleware/ResolveApiRole.php`; clients: `app/Models/ApiClient.php`
- API Access page (Administrators): `app/Http/Controllers/ApiClientController.php`, gate `manage-api-clients`
- Tests: `tests/Feature/Api/FeedApiTest.php`, `tests/Feature/ApiAccessTest.php`
