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
        'home' => ['routes' => ['home', 'home.en']],
        'about' => ['routes' => ['about', 'apropos']],
        'contact' => ['routes' => ['contact', 'nous-joindre']],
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

    // Scripts that copy a browser's user agent but not its other headers (Accept-Language, Sec-Fetch-Mode) are not counted
    // (TrackingEligibility::lacksBrowserHeaders)
    'require_browser_headers' => env('ANALYTICS_REQUIRE_BROWSER_HEADERS', true),

    /*
    | Visits from hosting companies and clouds are not counted: people browse from home, mobile and office networks,
    | while scrapers run on rented servers (TrackingEligibility::fromHosting). Networks are recognized by their number
    | (ASN) or their owner's name in the GeoLite2 ASN database. Not listed on purpose: Cloudflare, Akamai and Fastly,
    | which carry real people (iCloud Private Relay, Cloudflare WARP), and ordinary VPN companies.
    */
    'hosting_networks' => [
        'enabled' => env('ANALYTICS_EXCLUDE_HOSTING', true),
        'asns' => [
            16509, 14618, 8987,          // Amazon (AWS)
            15169, 396982, 19527,        // Google, Google Cloud
            8075, 8068,                  // Microsoft (Azure, and its email link scanners)
            31898,                       // Oracle Cloud
            14061,                       // DigitalOcean
            16276,                       // OVH
            24940, 213230,               // Hetzner
            63949,                       // Linode / Akamai Connected Cloud
            20473,                       // Vultr (The Constant Company)
            51167,                       // Contabo
            12876,                       // Scaleway
            60781, 16265, 28753,         // Leaseweb
            36351,                       // IBM Cloud (SoftLayer)
            45102, 37963,                // Alibaba Cloud
            132203, 45090,               // Tencent Cloud
            136907, 55990,               // Huawei Cloud
            47583,                       // Hostinger
            8560,                        // IONOS
            40676,                       // Psychz
            36007,                       // Kamatera
            398324, 398705, 398722,      // Censys (internet scanners)
        ],
        // Owner names, for their other network numbers (case-insensitive)
        'names' => 'amazon|google cloud|microsoft|digitalocean|\bovh\b|hetzner|linode|akamai connected cloud|vultr|constant company'
            . '|contabo|scaleway|leaseweb|alibaba|tencent|huawei cloud|oracle|censys',
    ],

    /*
    | A page view counts only once the page has loaded in a browser and stayed visible this many seconds (added up when
    | the visitor switches tabs): a small script in the page then sends its signal (POST /analytics/view). Scrapers that
    | don't run scripts, or leave at once, are not counted. A page's signal is accepted once, and only within the minutes below.
    */
    'confirm_seconds' => 3,
    'confirm_within_minutes' => 60,

    // Admin and Elder visits and downloads are not counted (they manage the site); also leaves the "views" counter as before
    'exclude_staff' => true,

    // Browsers sending Global Privacy Control (Sec-GPC: 1) are not counted
    'respect_gpc' => true,

    // The same visitor downloading the same file again within this many minutes counts once (refreshes, retries, PDF viewers)
    'dedup_minutes' => 30,

    /*
    | A download counts only if the same visitor had a counted page view that day (see confirm_seconds above): a file
    | can't run the script that shows a person is there, so a page seen first is the proof. Not counted: files fetched
    | directly by scrapers, but also people opening a file straight from an email or a bookmark without seeing a page first.
    | When analytics is off or the browser sends Global Privacy Control there are no page views to look at: the files'
    | "views" counter then counts as before. false: downloads only need the checks above.
    */
    'downloads_need_page_view' => (bool) env('ANALYTICS_DOWNLOADS_NEED_PAGE_VIEW', true),

    // Finished months are tabulated into monthly summaries, then their raw rows are deleted.
    // 0: deleted as soon as the month is tabulated; 1: the last tabulated month's raw rows are kept a month longer, as a backup
    'keep_closed_months' => (int) env('ANALYTICS_KEEP_CLOSED_MONTHS', 0),

    // Cities (and regions) with fewer events than this are shown as "Other" in reports and exports
    'min_location_count' => 5,

    'geoip' => [
        // MaxMind GeoLite2 City database (.mmdb), not in Git: downloaded from the MaxMind account, then kept current by analytics:update-geoip
        'database' => storage_path('app/geoip/GeoLite2-City.mmdb'),
        'edition' => 'GeoLite2-City',
        // MaxMind GeoLite2 ASN database: who runs each network (hosting_networks above), kept current the same way
        'asn_database' => storage_path('app/geoip/GeoLite2-ASN.mmdb'),
        'asn_edition' => 'GeoLite2-ASN',
        'account_id' => env('MAXMIND_ACCOUNT_ID'),
        'license_key' => env('MAXMIND_LICENSE_KEY'),

        // IP -> location lookups are remembered this long (keyed by the day's salted hash, never by the IP itself)
        'cache_minutes' => 60 * 24,
    ],

    // Local development only: Herd serves the site from 127.0.0.1, which has no location; this public IP is looked up instead
    'test_ip' => env('APP_ENV') === 'local' ? env('ANALYTICS_TEST_IP') : null,

];
