# Features in detail

How some features work, beyond the overview in the [README](../README.md#features).

## Bible study pages

A study's page (`/bible-studies/{id}`, `/etudes-bibliques/{id}`; `BibleStudyController::show`, [pages/bible-studies/show.blade.php](../resources/views/pages/bible-studies/show.blade.php)) shows:

- its banner image (the series' when it has none), title and passage;
- links back to the library and to its series, and the passage in Bible Gateway (NIV / SG21);
- its files in the page's language with the library's rules: question sheets for everyone, lectures and other files from the User role up, and a note on how many are hidden. When it has no files in that language, it points to the other language's page;
- the previous / next study of its series.

Library cards (image and title) and the home page's upcoming study link to it (`BibleStudy::page_url`). When search engines may index it: see [SEO.md](SEO.md#bible-study-pages).

## Event descriptions and summaries

In Manage Schedule, the Event modal's **Description and summary** button (beside the paperclip, for an event already saved) opens a modal with English and French tabs, each with a Description and a Summary (after the event).

- The editor ([components/inputs/rich-text.blade.php](../resources/views/components/inputs/rich-text.blade.php), `richText` in [resources/js/app.js](../resources/js/app.js)) writes paragraphs, bold, italic, underline, headings, lists and links; pasted text comes in as plain text.
- `ScheduleController::updateText` cleans it with `SafeHtml` and saves an emptied field as none.
- The event page shows them, and the description also feeds its search description and Google's event data (see [SEO.md](SEO.md#event-pages)).
- The event seeder only loaded the first events when the site was set up; running it again would replace every event.
