<?php

return [
    "title" => "Analytics",
    "intro" => "Visits to the public pages and downloads of Bible study documents, counted by the site itself, without cookies.",

    // Sections (tabs)
    "sections" => [
        "overview" => "Overview",
        "pages" => "Pages",
        "documents" => "Documents",
        "locations" => "Visitor Locations",
        "technology" => "Devices & Browsers",
        "monthly" => "Monthly Summary",
        "yearly" => "Yearly Summary",
    ],

    // Monthly / Yearly Summary
    "month" => "Month",
    "year" => "Year",
    "no_summary" => "No summary yet. Each month is summarized on the night after it ends; its summary then appears here.",
    "summary_of" => "Summary of :month, made on :date. Details of a month are deleted once it is summarized, so only these totals remain.",
    "year_of" => "{1} :year: 1 month summarized so far.|[2,*] :year: :count months summarized so far.",
    "summary_hint" => "Summaries of finished months. The current month is in the other sections.",
    "chart_traffic_monthly" => "Page views and visitors per month",
    "chart_downloads_monthly" => "Downloads per month",

    // CSV export
    "export_csv" => "Download CSV",
    "level" => "Level",
    "place" => "Place",
    "levels" => [
        "country" => "Country",
        "region" => "Region",
        "city" => "City",
    ],
    "kind" => "Kind",
    "value" => "Value",
    "category" => "Category",
    "total" => "Total",

    // Filters
    "period" => "Period",
    "ranges" => [
        "month" => "This month",
        "today" => "Today",
        "7d" => "Last 7 days",
        "30d" => "Last 30 days",
        "3m" => "Last 3 months",
        "12m" => "Last 12 months",
        "custom" => "Custom dates",
    ],
    "from" => "From",
    "to" => "To",
    "page" => "Page",
    "country" => "Country",
    "study" => "Bible study",
    "document" => "Document",
    "all_pages" => "All pages",
    "all_countries" => "All countries",
    "all_studies" => "All studies",
    "all_documents" => "All documents",
    "apply" => "Apply",
    "clear_filters" => "Clear filters",
    "showing" => ":from to :to",
    "details_from" => "Details are kept from :date. When a month ends, it is summarized and its details are deleted.",
    "nothing_yet" => "Nothing has been recorded yet.",
    "empty" => "Nothing recorded for this period.",

    // Figures
    "page_views" => "Page views",
    "visitors" => "Visitors",
    "visitors_hint" => "Visitor-days: each day's unique visitors added up (about :average a day)",
    "downloads" => "Downloads",
    "countries" => "Countries",
    "countries_hint" => "Approximate, from IP addresses",
    "share" => ":percent%",

    // Charts
    "chart_traffic" => "Page views and visitors per day",
    "chart_downloads" => "Downloads per day",
    "show_table" => "Show as a table",
    "day" => "Day",
    "group_by" => "Show the charts by",
    "groupings" => [
        "week" => "Week",
        "month" => "Month",
    ],
    "week_of" => "Week of :date",
    "chart_traffic_weekly" => "Page views and visitors per week",
    "chart_downloads_weekly" => "Downloads per week",
    "note_partial_week" => "Weeks run from Sunday to Saturday. The first or last week only counts the days from :from to :to.",
    "note_partial_month" => "The first or last month only counts the days from :from to :to.",
    "note_unfiltered" => "Finished months only keep their figures per page or per country, not both together nor per study or document: with these filters, they show 0.",
    "note_lists_from" => "The charts include finished months, but the lists below only cover :date onward. For earlier months, see the Monthly and Yearly Summaries.",
    "note_lists_none" => "The charts include finished months, but the lists below only cover the current month. For earlier months, see the Monthly and Yearly Summaries.",
    "week_date_format" => "MMM D", // Carbon isoFormat: "Nov 29"

    // Lists
    "top_pages" => "Most viewed pages",
    "top_documents" => "Most downloaded documents",
    "top_studies" => "Most downloaded Bible studies",
    "see_all" => "See all",
    "referrers" => "Other sites visitors came from",
    "direct" => "Page views without another site (typed, bookmarked, or a link within the site): :count",
    "languages_title" => "Language shown",
    "visitors_count" => "{1} :count visitor|[0,*] :count visitors",
    "column_document" => "Document",
    "column_study" => "Bible study",
    "column_type" => "Type",
    "column_language" => "Language",
    "column_format" => "Format",
    "column_downloads" => "Downloads",
    "column_visitors" => "Visitors",
    "by_format" => "By format",
    "by_type" => "By type",
    "by_language" => "By language",
    "by_audience" => "By visitor",
    "not_signed_in" => "Not signed in",
    "deleted" => "(deleted)",

    // Locations
    "by_country" => "Countries (page views)",
    "by_region" => "Regions (page views)",
    "by_city" => "Cities (page views)",
    "downloads_by_country" => "Downloads by country",
    "unknown_places" => "{0} Every page view has an approximate place.|{1} :count page view without a known place (private network, or address not found).|[2,*] :count page views without a known place (private network, or address not found).",
    "other_places" => "{1} Other (1 place)|[2,*] Other (:count places)",
    "unknown_region" => "Region unknown",
    "unknown_city" => "City unknown",
    "maxmind" => "This product includes GeoLite2 data created by MaxMind, available from",

    // Devices & browsers
    "devices_title" => "Devices",
    "browsers" => "Browsers",
    "systems" => "Operating systems",
    "devices" => [
        "desktop" => "Computer",
        "tablet" => "Tablet",
        "mobile" => "Phone",
    ],
    "technology_hint" => "From page views. Families only: no versions or device models are kept.",

    "languages" => [
        "en_CA" => "English",
        "fr_CA" => "French",
    ],

    // Counted pages (config/analytics.php)
    "page_names" => [
        "home" => "Home",
        "about" => "About",
        "contact" => "Contact",
        "giving" => "Giving",
        "privacy" => "Privacy Policy",
        "events" => "Events",
        "event" => "Event",
        "bible-studies" => "Bible Studies",
        "bible-study" => "Bible Study",
        "schedule" => "Bible Study Schedule",
    ],

    // About these figures
    "notes_title" => "About these figures",
    "note_visitors" => "Visitors are counted without cookies, with a code made from the connection and browser that changes every day. It is approximate: people sharing a network and browser count as one, one person on two devices counts as two, and the same person on different days counts again each day.",
    "note_locations" => "Places are estimated from IP addresses and are approximate: a city can be off by tens of kilometres, and VPNs, mobile networks and company networks can show another place. They never show where a person really is. Regions and cities with fewer than :count page views are grouped as \"Other\".",
    "note_downloads" => "A download is counted when the site delivers a file: a PDF opened in a tab or a DOCX saved. It doesn't show whether the file was read. The same visitor getting the same file again within :minutes minutes counts once.",
    "note_excluded" => "Not counted: Admin and Elder accounts; bots and other automated visits, including programs that don't send what a real browser sends and visits from data centres (cloud servers); pages that didn't stay visible at least 3 seconds in a browser; downloads by visitors who hadn't seen a page that day; and browsers that send Global Privacy Control.",
];
