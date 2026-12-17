<?php

namespace App\Support\GoogleCalendar;

use App\Enums\EventCategory;
use App\Models\Event;
use Illuminate\Support\Carbon;

/**
 * Turns a Google Calendar entry into the fields of an event of the site.
 * The description is not imported: it mostly holds Zoom links with their passcodes, and the event page shows it to everyone
 * who may see the event. A Zoom link goes to the location instead, which the site shows as "Via Zoom".
 */
class CalendarEventMapper
{
    // All-day entries: the site needs a time (changed afterwards in the Event modal)
    private const ALL_DAY_START = '09:00';
    private const ALL_DAY_END = '17:00'; // Last day, when the entry covers several days

    private const ZOOM_LINK = '~https?://(?:[\w-]+\.)*zoom\.(?:us|com)/[^\s"\'<>]+~i';

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    public function fields(array $entry): array
    {
        $title = mb_substr(trim((string) ($entry['summary'] ?? '')), 0, 80);
        [$start, $end] = $this->dates($entry);
        $location = $this->location($entry);

        return [
            'google_event_id' => $entry['id'],
            'title_en' => $title !== '' ? $title : null,
            'category' => $this->category($title, $start, $location),
            'start_date' => $start,
            'has_end_date' => $end !== null,
            'end_date' => $end,
            'location' => $location,
            'recurring' => false, // Each week comes from Google: "Copy to next week" must not copy it too
        ];
    }

    public function isAllDay(array $entry): bool
    {
        return isset($entry['start']['date']);
    }

    /**
     * [start, end or null], Montreal times as the events table keeps them.
     */
    private function dates(array $entry): array
    {
        if ($this->isAllDay($entry)) {
            $start = Carbon::parse($entry['start']['date'] . ' ' . self::ALL_DAY_START);
            $lastDay = Carbon::parse($entry['end']['date'])->subDay(); // Google's end date is the day after

            return [$start, $lastDay->gt($start) ? $lastDay->setTimeFromTimeString(self::ALL_DAY_END) : null];
        }

        $start = $this->localTime($entry['start']['dateTime']);
        $end = $this->localTime($entry['end']['dateTime']);

        return [$start, $end->gt($start) ? $end : null];
    }

    private function localTime(string $dateTime): Carbon
    {
        return Carbon::parse(Carbon::parse($dateTime)->setTimezone(Event::LOCAL_TIMEZONE)->format('Y-m-d H:i:s'));
    }

    /**
     * The entry's location; the Zoom link instead when it holds one, or when it only says "Zoom" and the description has one.
     */
    private function location(array $entry): ?string
    {
        $location = trim(html_entity_decode((string) ($entry['location'] ?? '')));

        $link = $this->zoomLink($location)
            ?? ($this->saysZoom($location) ? $this->zoomLink(html_entity_decode((string) ($entry['description'] ?? ''))) : null);

        return mb_substr($link ?? $location, 0, 1024) ?: null;
    }

    private function zoomLink(string $text): ?string
    {
        return preg_match(self::ZOOM_LINK, $text, $match) ? $match[0] : null;
    }

    private function saysZoom(string $location): bool
    {
        return (bool) preg_match('/^\W*(?:(?:via|on|par|sur)\s+)?zoom(?:\s+(?:meeting|call))?\W*$/iu', $location);
    }

    private function category(string $title, Carbon $start, ?string $location): EventCategory
    {
        $isOnline = $location !== null && ($this->saysZoom($location) || $this->zoomLink($location) !== null);

        return match (true) {
            $start->isSunday() && preg_match('/worship service|\bculte\b/iu', $title) === 1 => EventCategory::SUNDAY_SERVICE,
            preg_match('/bible stud(?:y|ies)|études? bibliques?/iu', $title) === 1 => $isOnline ? EventCategory::GBS_ONLINE : EventCategory::GBS_IN_PERSON,
            default => EventCategory::EVENT,
        };
    }
}
