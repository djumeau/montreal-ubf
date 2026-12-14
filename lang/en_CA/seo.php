<?php

// Search engines and link previews: the site name ends every page title, and the default description is used by
// pages that give none (keep it under about 160 characters, the length search results show)
return [
    "site_name" => "Montreal UBF",
    "default_description" => "A Christian community of students and families in Montreal, dedicated to Bible study and to sharing the gospel on campuses around the world.",

    // Church photo (public/images/ministry), the link-preview image when no slide is chosen: what it shows
    "default_image_alt" => "Members of Montreal UBF, seated and standing in rows for a group photo",

    // Descriptions of the pages with fixed content (under about 160 characters each)
    "pages" => [
        "about" => "Founded in 1991, Montreal UBF is part of the University Bible Fellowship church, a ministry in 96 countries. Read our mission and statement of faith.",
        "contact" => "Questions about our Bible studies, worship services or events? Send a message to Montreal UBF and we will get back to you soon.",
        "giving" => "Support the work of Montreal UBF: give in person during Sunday worship or online through Zeffy to support our ministry and for world campus evangelism.",
        "events" => "Upcoming and past events of Montreal UBF: Sunday worship services, conferences, Bible studies and fellowship activities.",
        "bible_studies" => "Bible study resources from Montreal UBF: question sheets and lectures (available for the community), organized by topical series and by books of the Bible.",
        "bible_study_schedule" => "Weekly schedule of Montreal UBF Bible studies and Sunday worship services, in person and online. Find a study and ask to join.",
        "privacy" => "How Montreal UBF handles your personal information under Quebec's Law 25: what the site collects, why, and your rights.",
    ],

    // Events page, when an event is coming up (else pages.events)
    "next_event" => "Next event: :title, :date. Upcoming and past events of Montreal UBF: worship services, conferences and activities.",

    // Bible study pages: the search description (see pages/bible-studies/show), then the site's name
    "study_description" => [
        "passage_series" => "Bible study on :passage from the series :series.",
        "passage" => "Bible study on :passage.",
        "title" => "Bible study: :title.",
        "sheets_both" => "Question sheet to download, in English and French.",
        "sheets_en" => "Question sheet to download, in English.",
        "sheets_fr" => "Question sheet to download, in French.",
    ],

    // Event pages: the place given to search engines for an event without a location (see Event::structuredData())
    "church" => [
        "name" => "Montreal UBF",
        "address" => "2627 rue Ryde, Montréal, QC, H3K 1R7",
    ],
];
