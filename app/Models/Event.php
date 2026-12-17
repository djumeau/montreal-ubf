<?php

namespace App\Models;

use App\Enums\EventCategory;
use App\Enums\Role;
use App\Support\LocalizedRoutes;
use App\Support\SafeHtml;
use App\Support\StudyStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class Event extends Model
{
    protected $table = 'events';

    // Roles an event can be reserved for, lowest first: the values the minimum_profile column accepts
    // (see the create_events_table migration; it has no Music role)
    public const MINIMUM_PROFILES = [Role::GUEST, Role::USER, Role::MEMBER, Role::LEADER, Role::ELDER, Role::ADMIN];

    // Image slots stored in the "images" JSON column
    public const IMAGE_TYPES = ['desktop', 'mobile', 'square'];

    // Length shown on the schedule when the event has no end time (or ends another day)
    public const SCHEDULE_DEFAULT_MINUTES = 90;

    // Where the events take place: dates are entered and stored as Montreal times (the app's clock is UTC)
    public const LOCAL_TIMEZONE = 'America/Toronto';

    protected $fillable = [
        'google_event_id', // Google Calendar entry it was imported from (null: made by hand)
        'title_en',
        'title_fr',
        'images',
        'category',
        'color',
        'minimum_profile',
        'bible_study_id',
        'start_date',
        'has_end_date',
        'end_date',
        'recurring',
        'location',
        'contact_name',
        'contact_email',
        'website_url',
        'featured_on_home_page',
        'featured_on_events_page',
        'description_en',
        'description_fr',
        'post_event_summary_en',
        'post_event_summary_fr',
    ];

    protected $casts = [
        'images' => 'array', // Keys: desktop (1920x1080), mobile (1200x800), square (1080x1080), in imageDirectory()
        'category' => EventCategory::class,
        'minimum_profile' => Role::class,
        'start_date' => 'datetime',
        'has_end_date' => 'boolean',
        'end_date' => 'datetime',
        'recurring' => 'boolean',
        'featured_on_home_page' => 'boolean',
        'featured_on_events_page' => 'boolean',
    ];

    /**
     * Relationship to the event's documents and media files.
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(EventAttachment::class, 'event_id');
    }

    /**
     * Group Bible studies: the Bible study being covered (null for other events).
     */
    public function bibleStudy(): BelongsTo
    {
        return $this->belongsTo(BibleStudy::class, 'bible_study_id');
    }

    /**
     * Events the viewer may see: a Guest minimum profile is open to everyone (visitors too),
     * the others need a role at that level or above.
     * Usage: Event::visibleTo($request->user())
     */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        $query->visibleToRole($user?->role ?? Role::GUEST);
    }

    /**
     * Events open to a role: those whose minimum profile is that role or one below it (used by the JSON API, which has a role but no user).
     * Usage: Event::visibleToRole(Role::MEMBER)
     */
    public function scopeVisibleToRole(Builder $query, Role $role): void
    {
        $roles = array_filter(Role::cases(), fn (Role $minimum) => $role->atLeast($minimum));

        $query->whereIn('minimum_profile', array_map(fn (Role $minimum) => $minimum->value, $roles));
    }

    /**
     * Whether the viewer may see this event and open its attachments (same rule as scopeVisibleTo()).
     */
    public function isVisibleTo(?User $user): bool
    {
        return $this->minimum_profile === Role::GUEST || (bool) $user?->role->atLeast($this->minimum_profile);
    }

    /**
     * Events shown on the public events page: every category except the group Bible studies.
     * Usage: Event::publicListing()
     */
    public function scopePublicListing(Builder $query): void
    {
        $query->whereNotIn('category', array_map(fn (EventCategory $category) => $category->value, EventCategory::BIBLE_STUDIES));
    }

    /**
     * Group Bible studies only (the Bible Study Schedule), the opposite of scopePublicListing().
     * Usage: Event::bibleStudies()
     */
    public function scopeBibleStudies(Builder $query): void
    {
        $query->whereIn('category', array_map(fn (EventCategory $category) => $category->value, EventCategory::BIBLE_STUDIES));
    }

    /**
     * Whether the event is a group Bible study (managed on the admin dashboard, not on the events page).
     */
    public function isBibleStudy(): bool
    {
        return in_array($this->category, EventCategory::BIBLE_STUDIES, true);
    }

    /**
     * Upcoming events: those whose end date (or start date without one) is not past yet.
     * Recurring events follow the same rule: each occurrence is its own event
     * (copied from week to week on Manage Schedule), so a past occurrence is a past event.
     */
    public function scopeUpcoming(Builder $query): void
    {
        $query->whereRaw('COALESCE(end_date, start_date) >= ?', [now()]);
    }

    /**
     * Past events: those whose end date (or start date without one) is past (the opposite of scopeUpcoming()).
     */
    public function scopePast(Builder $query): void
    {
        $query->whereRaw('COALESCE(end_date, start_date) < ?', [now()]);
    }

    /**
     * Events matching every word of the search text in their title, location or description (either language).
     * Usage: Event::search('camp kinkora')
     */
    public function scopeSearch(Builder $query, string $search = ''): void
    {
        $terms = $search === '' ? [] : preg_split('/\s+/', $search);

        foreach ($terms as $term) {
            $query->where(fn (Builder $q) => $q
                ->whereLike('title_en', "%{$term}%")
                ->orWhereLike('title_fr', "%{$term}%")
                ->orWhereLike('location', "%{$term}%")
                ->orWhereLike('description_en', "%{$term}%")
                ->orWhereLike('description_fr', "%{$term}%"));
        }
    }

    /**
     * Text colour for the event's colour: white or dark slate, whichever has the higher contrast
     * (WCAG relative luminance); null when the event has no valid "#RRGGBB" colour.
     * Usage: $event->color_text
     */
    protected function colorText(): Attribute
    {
        return Attribute::get(function () {
            if (! preg_match('/^#[0-9a-f]{6}$/i', (string) $this->color)) {
                return null;
            }

            $luminance = fn (string $hex) => collect(str_split(ltrim($hex, '#'), 2))
                ->map(fn ($pair) => hexdec($pair) / 255)
                ->map(fn ($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4)
                ->pipe(fn ($rgb) => 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2]);

            $background = $luminance($this->color);
            $dark = '#0F172A'; // slate-900
            $contrast = fn (float $a, float $b) => (max($a, $b) + 0.05) / (min($a, $b) + 0.05);

            return $contrast($background, 1.0) >= $contrast($background, $luminance($dark)) ? '#FFFFFF' : $dark;
        });
    }

    /**
     * Title in the current language, else the other one.
     * Usage: $event->current_title
     */
    protected function currentTitle(): Attribute
    {
        return Attribute::get(fn () => $this->translated('title'));
    }

    /**
     * Description in the current language, else the other one.
     * Usage: $event->current_description
     */
    protected function currentDescription(): Attribute
    {
        return Attribute::get(fn () => $this->translated('description'));
    }

    /**
     * Description in the current language as safe HTML: formatting tags kept (<p>, <ul>, <li>, <strong>, <a>...),
     * anything else removed; plain text keeps its line breaks. Print with {!! !!}.
     * Usage: {!! $event->description_html !!}
     */
    protected function descriptionHtml(): Attribute
    {
        return Attribute::get(fn () => SafeHtml::clean($this->current_description));
    }

    /**
     * Post-event summary in the current language as safe HTML (same rules as description_html). Print with {!! !!}.
     * Usage: {!! $event->post_event_summary_html !!}
     */
    protected function postEventSummaryHtml(): Attribute
    {
        return Attribute::get(fn () => SafeHtml::clean($this->current_post_event_summary));
    }

    /**
     * Whether every word of the search text is in the title, location or description (either language),
     * ignoring HTML tags, so "li" or "strong" don't match the markup. Follows scopeSearch().
     */
    public function matchesSearch(string $search): bool
    {
        $terms = $search === '' ? [] : preg_split('/\s+/', $search);

        $text = implode(' ', [
            $this->title_en,
            $this->title_fr,
            $this->location,
            html_entity_decode(strip_tags((string) $this->description_en)),
            html_entity_decode(strip_tags((string) $this->description_fr)),
        ]);

        foreach ($terms as $term) {
            if (mb_stripos($text, $term) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Post-event summary in the current language, else the other one.
     * Usage: $event->current_post_event_summary
     */
    protected function currentPostEventSummary(): Attribute
    {
        return Attribute::get(fn () => $this->translated('post_event_summary'));
    }

    /**
     * "{field}_fr" or "{field}_en" for the current language, falling back to the other language when empty.
     */
    private function translated(string $field): ?string
    {
        [$current, $other] = app()->getLocale() === 'fr_CA' ? ['fr', 'en'] : ['en', 'fr'];

        return $this->{"{$field}_{$current}"} ?: $this->{"{$field}_{$other}"};
    }

    /**
     * When the event takes place, in the current language: the day, then the start time and the end time when it ends that day,
     * e.g. "Tuesday, September 29th, 2026, 12:00 PM – 1:30 PM" / "Mardi 29 septembre 2026, 12 h 00 – 13 h 30".
     * Usage: $event->schedule_when
     */
    protected function scheduleWhen(): Attribute
    {
        return Attribute::get(function () {
            $timeFormat = __('bible-study-schedule/index.time_format');
            $when = ucfirst($this->start_date->isoFormat(__('bible-study-schedule/index.list_day_format')))
                . ', ' . $this->start_date->isoFormat($timeFormat);

            $endsThatDay = $this->has_end_date && $this->end_date?->isSameDay($this->start_date) && $this->end_date->gt($this->start_date);

            return $endsThatDay ? $when . ' – ' . $this->end_date->isoFormat($timeFormat) : $when;
        });
    }

    /**
     * When the event ends on the schedule: its end time when it ends the day it starts,
     * otherwise SCHEDULE_DEFAULT_MINUTES after its start.
     */
    public function scheduleEnd(): Carbon
    {
        $endsThatDay = $this->has_end_date && $this->end_date?->isSameDay($this->start_date) && $this->end_date->gt($this->start_date);

        return $endsThatDay ? $this->end_date->copy() : $this->start_date->copy()->addMinutes(self::SCHEDULE_DEFAULT_MINUTES);
    }

    /**
     * [start, end] of the event's block on the week grid, which shows the hours $from to $to:
     * kept inside the grid, with at least half an hour showing (also for events outside its hours).
     */
    public function scheduleSpan(int $from, int $to): array
    {
        $gridStart = $this->start_date->copy()->setTime($from, 0);
        $gridEnd = $this->start_date->copy()->setTime($to, 0);

        $start = $this->start_date->copy()->max($gridStart)->min($gridEnd->copy()->subMinutes(30));
        $end = $this->scheduleEnd()->min($gridEnd)->max($start->copy()->addMinutes(30));

        return [$start, $end];
    }

    /**
     * Whether both events are on the schedule at the same time (one ending when the other starts is not an overlap).
     */
    public function overlapsOnSchedule(Event $other): bool
    {
        return $this->start_date->lt($other->scheduleEnd()) && $other->start_date->lt($this->scheduleEnd());
    }

    /**
     * Where the event takes place: the full location, or "Via Zoom" / "Par Zoom" in place of a Zoom link
     * (the link itself is never given out here); null without a location.
     * Usage: $event->schedule_where
     */
    protected function scheduleWhere(): Attribute
    {
        return Attribute::get(fn () => $this->zoom_url !== null ? $this->location_name : ($this->location ?: null));
    }

    /**
     * The Zoom meeting link, when "location" holds one (e.g. https://us02web.zoom.us/j/1234567890); null for any other location.
     * Usage: $event->zoom_url
     */
    protected function zoomUrl(): Attribute
    {
        return Attribute::get(function () {
            $location = trim((string) $this->location);
            $host = strtolower((string) parse_url($location, PHP_URL_HOST));
            $isLink = in_array(parse_url($location, PHP_URL_SCHEME), ['http', 'https'], true);

            return $isLink && preg_match('/(^|\.)zoom\.(us|com)$/', $host) ? $location : null;
        });
    }

    /**
     * Location name: "Via Zoom" / "Par Zoom" for a Zoom link, else the part of "location" before the first comma,
     * e.g. "Montreal UBF" from "Montreal UBF, 2627 rue Ryde, Montréal, QC, H3K 1R7".
     * Usage: $event->location_name
     */
    protected function locationName(): Attribute
    {
        return Attribute::get(fn () => match (true) {
            $this->location === null => null,
            $this->zoom_url !== null => __('bible-study-schedule/index.via_zoom'),
            default => trim(explode(',', $this->location)[0]),
        });
    }

    /**
     * Address: the part of "location" after the first comma, e.g. "2627 rue Ryde, Montréal, QC, H3K 1R7";
     * null without one, and for a Zoom link.
     * Usage: $event->location_address
     */
    protected function locationAddress(): Attribute
    {
        return Attribute::get(fn () => $this->zoom_url === null && str_contains((string) $this->location, ',')
            ? trim(explode(',', $this->location, 2)[1])
            : null);
    }

    /**
     * Whether the location can be shown on Google Maps: it has an address and the event is not online.
     */
    public function hasMap(): bool
    {
        return $this->category !== EventCategory::GBS_ONLINE && $this->location_address !== null;
    }

    /**
     * Google Maps search for the full location; null when hasMap() is false.
     * Usage: $event->maps_url
     */
    protected function mapsUrl(): Attribute
    {
        return Attribute::get(fn () => $this->hasMap()
            ? 'https://www.google.com/maps/search/?api=1&query=' . urlencode($this->location)
            : null);
    }

    /**
     * Embedded Google Map of the full location (no API key needed); null when hasMap() is false.
     * Usage: <iframe src="{{ $event->maps_embed_url }}">
     */
    protected function mapsEmbedUrl(): Attribute
    {
        return Attribute::get(fn () => $this->hasMap()
            ? 'https://maps.google.com/maps?q=' . urlencode($this->location) . '&output=embed'
            : null);
    }

    /**
     * The event for search engines (schema.org Event, printed as JSON-LD on its page), in the current language:
     * name, start (and end when it has one, never the schedule's default length), in person or online, the place
     * (the church's address from lang/{locale}/seo.php without a location; the page itself online, never the Zoom
     * link), images, description as plain text and the organizer.
     * See https://developers.google.com/search/docs/appearance/structured-data/event
     * Usage: $event->structuredData()
     */
    public function structuredData(): array
    {
        // Montreal times kept as entered, then labelled with their time zone, e.g. 19:00 gives "...T19:00:00-05:00"
        $localTime = fn (Carbon $date) => $date->copy()->shiftTimezone(self::LOCAL_TIMEZONE)->toIso8601String();

        $url = route(LocalizedRoutes::nameIn('events.show', app()->getLocale()), $this);
        $isOnline = $this->zoom_url !== null || $this->category === EventCategory::GBS_ONLINE;

        $location = match (true) {
            $isOnline => ['@type' => 'VirtualLocation', 'url' => $url],
            blank($this->location) => ['@type' => 'Place', 'name' => __('seo.church.name'), 'address' => __('seo.church.address')],
            default => ['@type' => 'Place', 'name' => $this->location_name, 'address' => $this->location_address ?? $this->location],
        };

        $description = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $this->current_description))));

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => $this->current_title,
            'startDate' => $localTime($this->start_date),
            'endDate' => $this->has_end_date && $this->end_date ? $localTime($this->end_date) : null,
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => $isOnline
                ? 'https://schema.org/OnlineEventAttendanceMode'
                : 'https://schema.org/OfflineEventAttendanceMode',
            'location' => $location,
            'image' => array_values(array_unique(array_map(fn ($type) => $this->imageUrl($type), self::IMAGE_TYPES))),
            'description' => $description !== '' ? $description : null,
            'organizer' => [
                '@type' => 'Organization',
                'name' => __('seo.site_name'),
                'url' => route(__('nav.home.name')),
            ],
            'url' => $url,
        ], fn ($value) => $value !== null);
    }

    /**
     * Folder on the "public" disk holding this event's images,
     * storage/app/public/images/events/{category}/{start date}, e.g. images/events/conference/2026-11-20.
     */
    public function imageDirectory(): string
    {
        return 'images/events/' . $this->folderPath();
    }

    /**
     * Folder on the private "local" disk holding this event's attachments,
     * storage/app/private/documents/events/{category}/{start date}, e.g. documents/events/conference/2026-11-20.
     */
    public function documentDirectory(): string
    {
        return 'documents/events/' . $this->folderPath();
    }

    /**
     * Delete this event's image and attachment files, then their folders once empty.
     * Events of the same category starting the same day share those folders: the files they use are kept.
     */
    public function deleteFiles(): void
    {
        $this->deleteImageFiles(array_values($this->images ?? []));
        $this->deleteDocumentFiles($this->attachments->pluck('document_name')->all());
    }

    /**
     * Delete the named image files from this event's image folder (then the folder once empty),
     * except those another event of the same folder still uses.
     */
    public function deleteImageFiles(array $names): void
    {
        StudyStorage::delete(Storage::disk('public'), array_diff($names, $this->sharedImages()), $this->imageDirectory());
    }

    /**
     * Delete the named attachment files from this event's document folder (then the folder once empty),
     * except those another event of the same folder still uses.
     */
    public function deleteDocumentFiles(array $names): void
    {
        StudyStorage::delete(Storage::disk('local'), array_diff($names, $this->sharedDocuments()), $this->documentDirectory());
    }

    /**
     * Where this event's files are now, to hand to moveFilesFrom() once its category or start date has changed:
     * its two folders, and the file names other events of those folders use too.
     */
    public function fileLocations(): array
    {
        return [
            'imageDirectory' => $this->imageDirectory(),
            'documentDirectory' => $this->documentDirectory(),
            'sharedImages' => $this->sharedImages(),
            'sharedDocuments' => $this->sharedDocuments(),
        ];
    }

    /**
     * Bring this event's image and attachment files to its folders after its category or start date changed
     * ($old is fileLocations() from before the change). Files other events still use in the old folders are copied, the rest moved.
     */
    public function moveFilesFrom(array $old): void
    {
        $moves = [
            [Storage::disk('public'), array_values($this->images ?? []), $old['imageDirectory'], $this->imageDirectory(), $old['sharedImages']],
            [Storage::disk('local'), $this->attachments()->pluck('document_name')->all(), $old['documentDirectory'], $this->documentDirectory(), $old['sharedDocuments']],
        ];

        foreach ($moves as [$disk, $names, $oldDirectory, $newDirectory, $shared]) {
            if ($oldDirectory === $newDirectory) {
                continue;
            }

            foreach (array_intersect($names, $shared) as $name) {
                if ($disk->exists("{$oldDirectory}/{$name}")) {
                    $disk->copy("{$oldDirectory}/{$name}", "{$newDirectory}/{$name}");
                }
            }

            StudyStorage::move($disk, array_diff($names, $shared), $oldDirectory, $newDirectory);
        }
    }

    /**
     * The other events sharing this event's folders: same category, starting the same day.
     */
    private function folderMates(): Collection
    {
        return self::with('attachments')
            ->where('category', $this->category->value)
            ->whereDate('start_date', $this->start_date)
            ->whereKeyNot($this->id)
            ->get();
    }

    /**
     * Image file names used by the other events of this event's folder.
     */
    private function sharedImages(): array
    {
        return $this->folderMates()->flatMap(fn (Event $event) => array_values($event->images ?? []))->unique()->values()->all();
    }

    /**
     * Attachment file names used by the other events of this event's folder.
     */
    private function sharedDocuments(): array
    {
        return $this->folderMates()->flatMap(fn (Event $event) => $event->attachments->pluck('document_name'))->unique()->values()->all();
    }

    /**
     * Public URL of one of the event's own images (not the Bible study's, unlike imageUrl()); null without one.
     * Usage: $event->ownImageUrl('square' | 'desktop' | 'mobile')
     */
    public function ownImageUrl(string $type): ?string
    {
        $file = $this->images[$type] ?? null;

        return $file ? asset('storage/' . $this->imageDirectory() . '/' . $file) : null;
    }

    /**
     * "{category}/{start date}" part shared by imageDirectory() and documentDirectory(), e.g. "gbs_online/2026-10-07".
     */
    private function folderPath(): string
    {
        return $this->category->value . '/' . $this->start_date->format('Y-m-d');
    }

    /**
     * Public URL of one of the event's images. An event linked to a Bible study shows that study's image first,
     * else its series' image; then comes the event's own image, then the default events image.
     * Usage: $event->imageUrl('square' | 'desktop' | 'mobile')
     */
    public function imageUrl(string $type): string
    {
        // Only when the study or its series has that image: their own default image is not used for events
        $study = $this->bibleStudy;
        $seriesType = $type === 'square' ? 'thumbnail' : $type; // Series images call the square one "thumbnail"

        if (($study?->image_links[$type] ?? null) || ($study?->series?->images[$seriesType] ?? null)) {
            return $study->imageUrl($type);
        }

        if ($file = $this->images[$type] ?? null) {
            return asset('storage/' . $this->imageDirectory() . '/' . $file);
        }

        return asset("storage/images/events/events-{$type}.jpg");
    }

}
