<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Http\Resources\PrayerTopicResource;
use App\Models\Event;
use App\Models\PrayerTopic;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * JSON API read by other websites (routes/api.php). The role each request is answered with
 * was worked out by the ResolveApiRole middleware: Guest without a token, up to the client's max_role with one.
 */
class FeedController extends Controller
{
    // Most events sent at once
    private const EVENT_LIMIT = 100;

    // @desc Events of the events page open to the role: upcoming ones soonest first, or with ?when=past the past ones latest first
    // @route GET /api/events
    public function events(Request $request): AnonymousResourceCollection
    {
        $role = $this->role($request);
        $past = $request->query('when') === 'past';

        $events = Event::publicListing()
            ->visibleToRole($role)
            ->when($past, fn ($query) => $query->past()->orderByDesc('start_date'), fn ($query) => $query->upcoming()->orderBy('start_date'))
            ->with('bibleStudy.series') // imageUrl() looks at the linked Bible study and its series
            ->limit(self::EVENT_LIMIT)
            ->get();

        return EventResource::collection($events)->additional(['meta' => ['role' => $role->value]]);
    }

    // @desc Main prayer topics open to the role, in the order chosen on Manage Prayer Topics, each with its subtopics open to the role
    // @route GET /api/prayer-topics
    public function prayerTopics(Request $request): AnonymousResourceCollection
    {
        $role = $this->role($request);

        // Same rule as the home page: a subtopic only comes with its main topic, and only when it is open to the role too
        $topics = PrayerTopic::whereNull('parent_id')
            ->visibleToRole($role)
            ->with(['subtopics' => fn ($query) => $query->visibleToRole($role)])
            ->ordered()
            ->get();

        return PrayerTopicResource::collection($topics)->additional(['meta' => ['role' => $role->value]]);
    }

    /**
     * Role set by the ResolveApiRole middleware (Guest if it somehow didn't run).
     */
    private function role(Request $request): Role
    {
        return $request->attributes->get('api_role', Role::GUEST);
    }
}
