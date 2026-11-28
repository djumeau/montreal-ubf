<?php

/*
|--------------------------------------------------------------------------
| Analytics
|--------------------------------------------------------------------------
|
| First-party analytics of the public pages and the Bible study downloads (docs/ANALYTICS_IMPLEMENTATION.md).
| No raw IP address is stored: it is only used, in memory, to find an approximate location and the day's visitor key.
|
*/

return [

    // Off: nothing is recorded (the pages and downloads work as before)
    'enabled' => env('ANALYTICS_ENABLED', true),

    // Days and months follow Montreal time: a visit at 9 p.m. on the 31st belongs to that month
    'timezone' => 'America/Toronto',

    // Cache store of the visitor salt, the duplicate-download marks and the location lookups (see config/cache.php)
    'cache_store' => env('ANALYTICS_CACHE_STORE', 'analytics'),

    /*
    | Pages counted, by route name: the English and French routes of a page count as one page (its key).
    | Only these are counted, so the dashboard, login, documents, images and any new page are left out until added here.
    | "subject": route parameter holding the id of the study or event shown, so each one can be reported on.
    */
    'pages' => [
        'home' => ['routes' => ['home']],
        'about' => ['routes' => ['about', 'apropos']],
        'contact' => ['routes' => ['contact']],
        'giving' => ['routes' => ['giving', 'donner']],
        'privacy' => ['routes' => ['confidentiality', 'confidentialite']],
        'events' => ['routes' => ['events', 'evenements']],
        'event' => ['routes' => ['events.show', 'evenements.show'], 'subject' => 'event'],
        'bible-studies' => ['routes' => ['bible-studies', 'etudes-bibliques']],
        'bible-study' => ['routes' => ['bible-studies.show', 'etudes-bibliques.visionner'], 'subject' => 'id'],
        'schedule' => ['routes' => ['bible-study-schedule', 'horaire-etudes-bibliques']],
    ],

    /*
    | Bots, crawlers, link previews, monitors and scripts: user agents matching this pattern (case-insensitive) are not counted.
    | Requests without a user agent are not counted either. Bots that pretend to be a browser can't be told apart.
    */
    'bot_pattern' => 'bot|crawl|spider|slurp|archiver|indexer|scraper|scrapy|preview|facebookexternalhit|whatsapp|telegram'
        . '|discord|skype|embedly|lighthouse|pagespeed|headless|phantomjs|selenium|puppeteer|playwright|monitor|uptime'
        . '|pingdom|statuscake|curl|wget|python|java\/|go-http-client|okhttp|axios|node-fetch|undici|guzzle|libwww|httpclient'
        . '|postman|insomnia|feedfetcher|feedly|validator|semrush|ahrefs|mj12|dotbot|petalbot|yandex|baidu|bytespider|gptbot',

    // Admin and Elder visits and downloads are not counted (they manage the site); also leaves the "views" counter as before
    'exclude_staff' => true,

    // Browsers sending Global Privacy Control (Sec-GPC: 1) are not counted
    'respect_gpc' => true,

    // The same visitor downloading the same file again within this many minutes counts once (refreshes, retries, PDF viewers)
    'dedup_minutes' => 30,

    // Finished months are tabulated into monthly summaries, then their raw rows are deleted.
    // 0: deleted as soon as the month is tabulated; 1: the last tabulated month's raw rows are kept a month longer, as a backup
    'keep_closed_months' => (int) env('ANALYTICS_KEEP_CLOSED_MONTHS', 0),

    // Cities (and regions) with fewer events than this are shown as "Other" in reports and exports
    'min_location_count' => 5,

    'geoip' => [
        // MaxMind GeoLite2 City database (.mmdb), not in Git: downloaded from the MaxMind account, then kept current by analytics:update-geoip
        'database' => storage_path('app/geoip/GeoLite2-City.mmdb'),
        'edition' => 'GeoLite2-City',
        'account_id' => env('MAXMIND_ACCOUNT_ID'),
        'license_key' => env('MAXMIND_LICENSE_KEY'),

        // IP -> location lookups are remembered this long (keyed by the day's salted hash, never by the IP itself)
        'cache_minutes' => 60 * 24,
    ],

    // Local development only: Herd serves the site from 127.0.0.1, which has no location; this public IP is looked up instead
    'test_ip' => env('APP_ENV') === 'local' ? env('ANALYTICS_TEST_IP') : null,

];
