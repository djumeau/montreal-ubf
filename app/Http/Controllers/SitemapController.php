<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\BibleStudy;
use App\Models\Event;
use App\Support\LocalizedRoutes;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /**
     * Public pages listed for search engines, by English route name (the French one comes from
     * config/localized-routes.php). A new public page is added here, and to that file.
     */
    private const PAGES = [
        'home.en',
        'about',
        'events',
        'bible-studies',
        'bible-study-schedule',
        'giving',
        'contact',
        'confidentiality',
    ];

    // @desc The sitemap: every page search engines may index, in both languages, each with the address of its other
    //       language version (as the pages' hreflang tags). Built on each request, so a new event is listed at once.
    //       Bible study pages are listed once they have a question sheet (BibleStudy::scopeIndexable, the rule their
    //       noindex follows). Left out: the other study pages, events for members only, the group Bible studies (no
    //       public page), and everything behind a login
    // @route GET /sitemap.xml
    public function index(): Response
    {
        $entries = [];

        foreach (self::PAGES as $page) {
            $entries = [...$entries, ...$this->entries($page, [])];
        }

        $events = Event::publicListing()
            ->where('minimum_profile', Role::GUEST)
            ->orderByDesc('start_date')
            ->get();

        foreach ($events as $event) {
            $entries = [...$entries, ...$this->entries('events.show', ['event' => $event], $event->updated_at)];
        }

        foreach (BibleStudy::indexable()->orderBy('id')->get() as $study) {
            $entries = [...$entries, ...$this->entries('bible-studies.show', ['id' => $study->id], $study->updated_at)];
        }

        return response()
            ->view('sitemap', ['entries' => $entries])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /**
     * The two entries of a page, one per language, each listing both addresses:
     * [['loc', 'lastmod', 'alternates' => ['fr-CA' => url, 'en-CA' => url, 'x-default' => url]], ...]
     */
    private function entries(string $englishName, array $parameters, $updatedAt = null): array
    {
        $alternates = [
            'fr-CA' => route(LocalizedRoutes::nameIn($englishName, 'fr_CA'), $parameters),
            'en-CA' => route($englishName, $parameters),
        ];
        $alternates['x-default'] = $alternates['fr-CA']; // French, the site's default language (as the pages say)

        return [
            ['loc' => $alternates['fr-CA'], 'lastmod' => $updatedAt, 'alternates' => $alternates],
            ['loc' => $alternates['en-CA'], 'lastmod' => $updatedAt, 'alternates' => $alternates],
        ];
    }
}
