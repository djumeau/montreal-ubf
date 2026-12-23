<?php

/*
 * The site's features, shown as a table on the dashboard's Maintenance page (Administrators) and downloadable as a
 * Word document. Their names and descriptions are in lang/{locale}/dashboard/maintenance/features.php, under the same key.
 *
 * Add a feature here when it is built, and keep it up to date:
 *   - area:          public | accounts | dashboard | technical
 *   - status:        planned | in_progress | live
 *   - live_since:    date it went live (Y-m-d), null until then
 *   - personal_data: true when it collects, stores, shows or sends personal information, cookies or browser storage,
 *                    or passes anything to an outside service. Such a feature, live after privacy_policy_updated, is
 *                    flagged "Update needed" until the Privacy Policy is updated...
 *   - privacy_reviewed: ...or until this date (Y-m-d) is set, the day its effect on the Privacy Policy was checked and
 *                    nothing had to change
 *
 * The dates of the features already built come from the Git history.
 */

return [

    // Date of the current Privacy Policy (shown at the top of /confidentialite and /confidentiality).
    // Change it with every edit of the policy (lang/{locale}/home/index.php, "privacy"): it clears the flags above
    'privacy_policy_updated' => '2026-12-23',

    'features' => [
        'home' => ['area' => 'public', 'status' => 'live', 'live_since' => '2026-06-19', 'personal_data' => false],
        'events' => ['area' => 'public', 'status' => 'live', 'live_since' => '2026-06-29', 'personal_data' => false],
        'bible-studies' => ['area' => 'public', 'status' => 'live', 'live_since' => '2026-08-06', 'personal_data' => false],
        'accounts' => ['area' => 'accounts', 'status' => 'live', 'live_since' => '2026-08-14', 'personal_data' => true],
        'event-map' => ['area' => 'public', 'status' => 'live', 'live_since' => '2026-08-24', 'personal_data' => true],
        'manage-users' => ['area' => 'dashboard', 'status' => 'live', 'live_since' => '2026-09-14', 'personal_data' => true],
        'privacy-consent' => ['area' => 'public', 'status' => 'live', 'live_since' => '2026-09-17', 'personal_data' => true],
        'manage-series-studies' => ['area' => 'dashboard', 'status' => 'live', 'live_since' => '2026-09-23', 'personal_data' => false],
        'contact-form' => ['area' => 'public', 'status' => 'live', 'live_since' => '2026-09-18', 'personal_data' => true],
        'study-schedule' => ['area' => 'public', 'status' => 'live', 'live_since' => '2026-09-30', 'personal_data' => false],
        'manage-schedule' => ['area' => 'dashboard', 'status' => 'live', 'live_since' => '2026-10-01', 'personal_data' => false],
        'manage-inquiries' => ['area' => 'dashboard', 'status' => 'live', 'live_since' => '2026-10-02', 'personal_data' => true],
        'prayer-topics' => ['area' => 'public', 'status' => 'live', 'live_since' => '2026-10-06', 'personal_data' => false],
        'event-files' => ['area' => 'dashboard', 'status' => 'live', 'live_since' => '2026-10-06', 'personal_data' => false],
        'manage-home-page' => ['area' => 'dashboard', 'status' => 'live', 'live_since' => '2026-10-08', 'personal_data' => false],
        'analytics' => ['area' => 'dashboard', 'status' => 'live', 'live_since' => '2026-11-28', 'personal_data' => true],
        'inquiry-location' => ['area' => 'dashboard', 'status' => 'live', 'live_since' => '2026-11-28', 'personal_data' => true],
        'json-api' => ['area' => 'technical', 'status' => 'live', 'live_since' => '2026-11-30', 'personal_data' => true],
        'seo' => ['area' => 'technical', 'status' => 'live', 'live_since' => '2026-12-04', 'personal_data' => false],
        'image-optimization' => ['area' => 'technical', 'status' => 'live', 'live_since' => '2026-12-05', 'personal_data' => false],
        'event-descriptions' => ['area' => 'dashboard', 'status' => 'live', 'live_since' => '2026-12-05', 'personal_data' => false],
        'study-pages' => ['area' => 'public', 'status' => 'live', 'live_since' => '2026-12-05', 'personal_data' => false],
        'api-access' => ['area' => 'dashboard', 'status' => 'live', 'live_since' => '2026-12-09', 'personal_data' => true],
        'light-mode' => ['area' => 'public', 'status' => 'live', 'live_since' => '2026-12-13', 'personal_data' => true],
        'old-addresses' => ['area' => 'technical', 'status' => 'live', 'live_since' => '2026-12-14', 'personal_data' => false],
        'calendar-import' => ['area' => 'dashboard', 'status' => 'live', 'live_since' => '2026-12-17', 'personal_data' => true],
        'maintenance' => ['area' => 'dashboard', 'status' => 'live', 'live_since' => '2026-12-23', 'personal_data' => false],
    ],

];
