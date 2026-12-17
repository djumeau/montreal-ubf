<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Support\GoogleCalendar\CalendarWeek;
use App\Support\GoogleCalendar\GoogleCalendarException;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Import Calendar Events modal of Manage Schedule: lists a week of the ministry's Google Calendar, and adds its events to
 * the site one at a time. Called by the page itself (importCalendar in app.js), so every answer is JSON, errors included
 * (bootstrap/app.php). Google Calendar is only read, never changed.
 */
class CalendarImportController extends Controller
{
    public function __construct(private CalendarWeek $week) {}

    // @desc List a week of the Google Calendar: next week, or the one holding ?date=; ?refresh=1 asks Google again
    // @route GET /manage-schedule/google-calendar
    public function index(Request $request): JsonResponse
    {
        $this->authorizeManager($request);
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'refresh' => ['nullable', 'boolean']]);

        return $this->answer($request, refresh: $request->boolean('refresh'));
    }

    // @desc Add an event of the Google Calendar to the site (nothing is added twice)
    // @route POST /manage-schedule/google-calendar
    public function store(Request $request): JsonResponse
    {
        $this->authorizeManager($request);
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'google_event_id' => ['required', 'string', 'max:255'],
            'minimum_profile' => ['required', Rule::in(array_column(Event::MINIMUM_PROFILES, 'value'))],
        ]);

        return $this->answer($request, function (Collection $entries) use ($validated) {
            $entry = $entries->get($validated['google_event_id']);
            abort_if($entry === null, 404, __('dashboard/manage-study-schedule/index.import_not_found'));

            // The title, times and place come from Google, not from the page
            Event::firstOrCreate(
                ['google_event_id' => $validated['google_event_id']],
                $entry['fields'] + ['minimum_profile' => $validated['minimum_profile']],
            );
        });
    }

    // @desc Remove an imported event from the site (it stays in the Google Calendar); events made by hand are refused
    // @route DELETE /manage-schedule/google-calendar/{event}
    public function destroy(Request $request, Event $event): JsonResponse
    {
        $this->authorizeManager($request);
        abort_if($event->google_event_id === null, 404);
        $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        return $this->answer($request, fn () => $event->delete());
    }

    private function authorizeManager(Request $request): void
    {
        // Double layer check at the controller endpoint
        if (!$request->user()->canManageRoles()) {
            abort(403, __('home/index.unauthorized'));
        }
    }

    /**
     * The week as the modal shows it, after $change (if any). Google is read first: when it can't be, nothing is changed.
     */
    private function answer(Request $request, ?Closure $change = null, bool $refresh = false): JsonResponse
    {
        $date = $request->filled('date') ? Carbon::createFromFormat('!Y-m-d', $request->input('date')) : today()->addWeek();
        $start = $date->startOfWeek(CarbonInterface::SUNDAY);

        try {
            $entries = $this->week->entries($start, $refresh);
        } catch (GoogleCalendarException $e) {
            Log::warning('Import Calendar Events: ' . $e->getMessage());

            return response()->json(['message' => __('dashboard/manage-study-schedule/index.'
                . ($e->notConfigured ? 'import_not_configured' : 'import_unreachable'))], 502);
        }

        if ($change) {
            $change($entries);
        }

        return response()->json([
            'week' => [
                'start' => $start->toDateString(),
                'previous' => $start->copy()->subWeek()->toDateString(),
                'next' => $start->copy()->addWeek()->toDateString(),
                'label' => ScheduleController::weekLabel($start, $start->copy()->addDays(6)),
            ],
            'rows' => $this->week->rows($start, $entries),
        ]);
    }
}
