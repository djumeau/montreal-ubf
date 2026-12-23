<?php

/*
 * Names and descriptions of the site's features, one per key of config/site-features.php (Maintenance page).
 */

return [
    'home' => ['name' => 'Home page', 'description' => 'Hero slideshow, events featured on the home page, and the Bible study of the next Sunday service.'],
    'events' => ['name' => 'Events', 'description' => 'Public list and detail pages of events, in both languages.'],
    'bible-studies' => ['name' => 'Bible study library', 'description' => 'Studies browsable by series, book or keyword; question sheets for everyone, other files for signed-in users.'],
    'accounts' => ['name' => 'Accounts and profile', 'description' => 'Sign-in, roles, profile (name, email, password, profile picture) and account deletion. Accounts are created by Elders and Administrators.'],
    'event-map' => ['name' => 'Event map (Google Maps)', 'description' => 'Map on event pages, loaded from Google only after "Accept All" on the consent banner.'],
    'manage-users' => ['name' => 'Manage Users', 'description' => 'Add accounts, change roles, reset passwords, delete accounts; welcome and reset emails.'],
    'privacy-consent' => ['name' => 'Privacy Policy and consent banner', 'description' => 'Law 25 privacy policy, consent banner and "Cookie preferences" link; the banner comes back when the policy changes.'],
    'contact-form' => ['name' => 'Contact form', 'description' => 'Messages stored for the dashboard, copied to the church inbox (Gmail), with a confirmation email; spam protection without CAPTCHA.'],
    'manage-series-studies' => ['name' => 'Manage Series and Studies', 'description' => 'Study series, studies, their images and PDF/DOCX attachments per language.'],
    'study-schedule' => ['name' => 'Bible study schedule', 'description' => 'The upcoming weekly studies and services.'],
    'manage-schedule' => ['name' => 'Manage Schedule', 'description' => 'Events, recurring events copied to the next week.'],
    'manage-inquiries' => ['name' => 'Manage Inquiries', 'description' => 'Contact form messages: read, answered, follow-up note, delete.'],
    'prayer-topics' => ['name' => 'Prayer topics', 'description' => 'Prayer topics on the site, public or for signed-in users, managed in the dashboard.'],
    'event-files' => ['name' => 'Event images and attachments', 'description' => 'Images and documents of an event; access follows the event\'s minimum role.'],
    'manage-home-page' => ['name' => 'Manage Home Page', 'description' => 'Hero slideshow images, link-preview image, site title and description, picture descriptions.'],
    'analytics' => ['name' => 'Analytics', 'description' => 'First-party visit and download statistics, without cookies; approximate location (GeoLite2); monthly totals.'],
    'inquiry-location' => ['name' => 'Place of contact messages', 'description' => 'Approximate city, region and country of a contact form message, estimated from the IP address (not kept).'],
    'json-api' => ['name' => 'JSON API', 'description' => 'Events and public prayer topics for authorized partner websites.'],
    'seo' => ['name' => 'Search engines (SEO)', 'description' => 'Page titles and descriptions, link previews, language addresses, sitemap, event details for Google.'],
    'image-optimization' => ['name' => 'Image optimization', 'description' => 'Uploaded images resized and converted to WebP; existing images recompressed.'],
    'event-descriptions' => ['name' => 'Event descriptions and summaries', 'description' => 'Rich-text description and post-event summary in both languages.'],
    'study-pages' => ['name' => 'Bible study pages', 'description' => 'A page per study with its files, its series and the previous / next study.'],
    'api-access' => ['name' => 'API Access', 'description' => 'Tokens of the partner websites reading the JSON API (Administrators).'],
    'light-mode' => ['name' => 'Dark / light mode', 'description' => 'Switch at the top of the public pages; the choice is saved in the browser.'],
    'old-addresses' => ['name' => 'Old addresses', 'description' => 'Addresses of earlier versions of the site sent to today\'s pages (301).'],
    'calendar-import' => ['name' => 'Google Calendar import', 'description' => 'Manage Schedule reads a week of the ministry\'s Google Calendar and adds its events to the site.'],
    'maintenance' => ['name' => 'Maintenance', 'description' => 'Clear caches, run migrations, this feature summary (Administrators).'],
];
