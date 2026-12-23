<?php

return [
    "title" => "Maintenance",
    "intro" => "Run after a deploy. Back up the database before running migrations.",
    "clear_caches" => "Clear caches",
    "run_migrations" => "Run migrations",
    "migrate_confirm" => "Run the pending migrations? Back up the database first.",
    "up_to_date" => "All migrations have been run. Run migrations becomes active when a new migration file is deployed.",
    "waiting_to_run" => "Migrations waiting to run:",
    "no_migrations_to_run" => "No migrations to run.",
    "result" => "Result",
    "migration_status" => "Migration status",

    // Site features and the Privacy Policy (config/site-features.php)
    "features_title" => "Site features",
    "features_intro" => "What the site does, when each feature went live, and whether the Privacy Policy describes it. The list is kept in config/site-features.php: add a feature there when it is built.",
    "download_word" => "Download (Word)",
    "privacy_policy_date" => "Privacy Policy last updated: :date",
    "privacy_ok" => "The Privacy Policy describes every live feature that handles personal data.",
    "privacy_update_needed" => "Privacy Policy update needed: :count feature handles personal data and went live after the policy's date (:features).|Privacy Policy update needed: :count features handle personal data and went live after the policy's date (:features).",
    "privacy_update_how" => "Update the policy text (lang/*/home/index.php, \"privacy\"), then its date in config/site-features.php (privacy_policy_updated). If a feature changes nothing in the policy, set its privacy_reviewed date instead.",
    "open_privacy_page" => "Open the Privacy Policy",
    "sidebar_badge" => "Privacy Policy update needed",
    "features_document_title" => "Montreal UBF website: features",
    "features_file_name" => "Montreal UBF site features",
    "features_generated" => "Generated on :date",

    "feature" => "Feature",
    "description" => "Description",
    "area_heading" => "Area",
    "status_heading" => "Status",
    "live_since" => "Live since",
    "personal_data" => "Personal data",
    "privacy_heading" => "Privacy Policy",
    "yes" => "Yes",
    "no" => "No",

    "area" => [
        "public" => "Public site",
        "accounts" => "Accounts",
        "dashboard" => "Dashboard",
        "technical" => "Technical",
    ],
    "status" => [
        "planned" => "Planned",
        "in_progress" => "In progress",
        "live" => "Live",
    ],
    "privacy" => [
        "covered" => "Covered",
        "update_needed" => "Update needed",
        "reviewed" => "Reviewed, no change",
        "not_needed" => "Not needed",
        "not_live" => "When live",
    ],
];
