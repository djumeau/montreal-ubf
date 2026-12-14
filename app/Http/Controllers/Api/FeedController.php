<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Http\Resources\PrayerTopicResource;
use App\Models\Event;
use App\Models\PrayerTopic;
use App\Support\HeroImages;
use App\Support\SiteText;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * JSON API read by other websites (routes/api.php). Events are answered with the role worked out by the
 * ResolveApiRole middleware: Guest without a token, up to the client's max_role with one. Prayer topics are always public ones,
 * and the site's card is the same for everyone.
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

    // @desc Main prayer topics open to everyone (Guest), in the order chosen on Manage Prayer Topics, each with its public subtopics.
    //       Whatever the token: topics for the User role and above stay within the church ministry (they can name people
    //       and their circumstances), so they never leave the site
    //       (see the Privacy Policy, section 5)
    // @route GET /api/prayer-topics
    public function prayerTopics(): AnonymousResourceCollection
    {
        $role = Role::GUEST;

        // Same rule as the home page: a subtopic only comes with its main topic, and only when it is public too
        $topics = PrayerTopic::whereNull('parent_id')
            ->visibleToRole($role)
            ->with(['subtopics' => fn ($query) => $query->visibleToRole($role)])
            ->ordered()
            ->get();

        return PrayerTopicResource::collection($topics)->additional(['meta' => ['role' => $role->value]]);
    }

    // @desc The site itself, for a card or link on another website: its name, description and home page in both languages,
    //       and the image chosen on Manage Home Page ("Use for link previews"), else the church photo. Same for every role
    // @route GET /api/site
    public function site(): JsonResponse
    {
        $text = fn (string $key) => ['en' => __($key, [], 'en_CA'), 'fr' => __($key, [], 'fr_CA')];

        return response()->json([
            'data' => [
                'name' => $text('seo.site_name'),
                'description' => ['en' => SiteText::description('en_CA'), 'fr' => SiteText::description('fr_CA')],
                'url' => ['en' => route('home.en'), 'fr' => route('home')],
                'image' => HeroImages::siteImage(),
            ],
            'meta' => ['role' => Role::GUEST->value],
        ]);
    }

    /**
     * Role set by the ResolveApiRole middleware (Guest if it somehow didn't run).
     */
    private function role(Request $request): Role
    {
        return $request->attributes->get('api_role', Role::GUEST);
    }
}
