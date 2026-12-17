<?php

namespace App\Support\GoogleCalendar;

use App\Models\Event;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A week (Sunday to Saturday) of the Google Calendar, next to the events the site already has: the rows of the Import Calendar
 * Events modal.
 */
class CalendarWeek
{
    public function __construct(private GoogleCalendarClient $client, private CalendarEventMapper $mapper) {}

    /**
     * The entries starting that week, by their Google id: ['fields' => the event to create, 'all_day' => bool].
     * An entry begun the week before (Google sends it too) belongs to that week.
     *
     * @throws GoogleCalendarException
     */
    public function entries(Carbon $start, bool $refresh = false): Collection
    {
        $end = $start->copy()->addDays(6)->endOfDay();

        return collect($this->client->week($start, $refresh))
            ->map(fn (array $entry) => ['fields' => $this->mapper->fields($entry), 'all_day' => $this->mapper->isAllDay($entry)])
            ->filter(fn (array $entry) => $entry['fields']['start_date']->between($start->copy()->startOfDay(), $end))
            ->keyBy('fields.google_event_id')
            ->sortBy(fn (array $entry) => $entry['fields']['start_date']->toDateString()
                . ($entry['all_day'] ? ' ' : $entry['fields']['start_date']->format(' H:i'))); // All-day entries first
    }

    /**
     * One row per entry, as the modal shows it: already on the site or not, and which events it is in conflict with.
     */
    public function rows(Carbon $start, Collection $entries): array
    {
        $imported = Event::whereIn('google_event_id', $entries->keys())->get()->keyBy('google_event_id');

        // Up to a week more: an entry over several days can end after the week
        $siteEvents = Event::whereBetween('start_date', [$start->copy()->startOfDay(), $start->copy()->addWeeks(2)])
            ->orderBy('start_date')->get();

        return $entries->map(function (array $entry, string $id) use ($imported, $siteEvents) {
            $candidate = new Event($entry['fields']);
            $event = $imported->get($id);

            return [
                'google_event_id' => $id,
                'title' => $candidate->title_en ?? $candidate->category->label(),
                'day' => ucfirst($candidate->start_date->isoFormat(__('bible-study-schedule/index.list_day_format'))),
                'time' => $this->time($candidate, $entry['all_day']),
                'all_day' => $entry['all_day'],
                'type' => $candidate->category->label(),
                'place' => $candidate->location_name, // "Via Zoom" for a Zoom link: the link itself is not sent
                'conflicts' => $event ? [] : $this->conflicts($candidate, $entry['all_day'], $siteEvents),
                'added' => $event !== null,
                'destroy_url' => $event ? route('calendar-import.destroy', $event) : null,
            ];
        })->values()->all();
    }

    /**
     * The site's events at the same time (the rule of the warning shown after saving an event), or the same day(s)
     * for an all-day entry, e.g. "Genesis (8:00 PM – 9:30 PM)".
     */
    private function conflicts(Event $candidate, bool $allDay, Collection $siteEvents): array
    {
        $timeFormat = __('bible-study-schedule/index.time_format');
        $lastDay = ($candidate->end_date ?? $candidate->start_date)->copy()->endOfDay();

        return $siteEvents
            ->filter(fn (Event $other) => $allDay
                ? $other->start_date->between($candidate->start_date->copy()->startOfDay(), $lastDay)
                : $candidate->overlapsOnSchedule($other))
            ->map(fn (Event $other) => ($other->current_title ?: $other->category->label())
                . ' (' . $other->start_date->isoFormat($timeFormat) . ' – ' . $other->scheduleEnd()->isoFormat($timeFormat) . ')')
            ->values()->all();
    }

    /**
     * "11:00 AM – 1:00 PM", or "All day"; the last day is named when it isn't the first, e.g. "All day – Dec 27".
     */
    private function time(Event $candidate, bool $allDay): string
    {
        $timeFormat = __('bible-study-schedule/index.time_format');
        $end = $candidate->end_date;
        $lastDay = $end && !$end->isSameDay($candidate->start_date) ? $end->isoFormat(__('bible-study-schedule/index.day_format')) : null;

        if ($allDay) {
            return __('dashboard/manage-study-schedule/index.import_all_day') . ($lastDay ? ' – ' . $lastDay : '');
        }

        return $candidate->start_date->isoFormat($timeFormat)
            . ($end ? ' – ' . ($lastDay ? $lastDay . ', ' : '') . $end->isoFormat($timeFormat) : '');
    }
}
