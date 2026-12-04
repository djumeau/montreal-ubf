<?php

namespace App\Support\Analytics;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Whether a request is counted (config/analytics.php).
 *
 * - visitor(): the rules for any counted request (page or download): a GET request that isn't a prefetch, and person().
 * - person(): analytics on, from a browser that isn't a bot, sends the headers a real browser sends, doesn't come from a hosting
 *   company or cloud, doesn't send Global Privacy Control, and isn't an Admin / Elder.
 * - page(): which public page a request showed, if it is one of the counted pages and was shown successfully.
 */
class TrackingEligibility
{
    /** @var array<string, string>|null Route name => page key, e.g. "apropos" => "about" */
    private ?array $routePages = null;

    public function __construct(private readonly NetworkLookup $networks)
    {
    }

    public function visitor(Request $request): bool
    {
        return $request->isMethod('GET') // HEAD requests and form posts aren't views
            && !$this->isPrefetch($request)
            && $this->person($request);
    }

    /**
     * The checks on who sent a request, whatever it is: a page, or the page's signal that it was seen (a POST).
     */
    public function person(Request $request): bool
    {
        return config('analytics.enabled')
            && !$this->isBot($request->userAgent())
            && !$this->lacksBrowserHeaders($request)
            && !$this->fromHosting($request)
            && !$this->optedOut($request)
            && !$this->isStaff($request->user());
    }

    /**
     * The counted page a request showed, e.g. ['key' => 'bible-study', 'route' => 'etudes-bibliques.visionner', 'subject_id' => 12];
     * null for other routes, errors, redirects and anything other than an HTML page.
     */
    public function page(Request $request, Response $response): ?array
    {
        $route = $request->route()?->getName();
        $key = $route ? $this->routePages()[$route] ?? null : null;

        if (!$key
            || $response->getStatusCode() !== 200
            || !str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            return null;
        }

        return [
            'key' => $key,
            'route' => $route,
            'subject_id' => $this->subjectId($request, config("analytics.pages.{$key}.subject")),
        ];
    }

    public function isBot(?string $userAgent): bool
    {
        return trim((string) $userAgent) === ''
            || preg_match('/' . config('analytics.bot_pattern') . '/i', $userAgent) === 1;
    }

    /**
     * Scripts pretending to be a browser: they copy a browser's user agent but not the other headers a browser sends.
     * - Every browser sends Accept-Language (the languages set in it).
     * - Chrome (and Edge, Opera, Samsung Internet...) since version 80 and Firefox since 90 send Sec-Fetch-Mode on every
     *   request. Not required on iPhones and iPads, where every browser is Safari underneath and older iOS versions don't send it.
     */
    public function lacksBrowserHeaders(Request $request): bool
    {
        if (!config('analytics.require_browser_headers')) {
            return false;
        }

        if (trim((string) $request->header('Accept-Language')) === '') {
            return true;
        }

        $userAgent = (string) $request->userAgent();

        if (preg_match('/iPhone|iPad|iPod/i', $userAgent)) {
            return false;
        }

        $modern = (preg_match('#Chrome/(\d+)#', $userAgent, $chrome) && (int) $chrome[1] >= 80)
            || (preg_match('#Firefox/(\d+)#', $userAgent, $firefox) && (int) $firefox[1] >= 90);

        return $modern && trim((string) $request->header('Sec-Fetch-Mode')) === '';
    }

    /**
     * Sent from a hosting company or cloud (Amazon, Google Cloud, OVH...), where scrapers run, not people
     * (config('analytics.hosting_networks')). The address is only looked up, never kept.
     */
    public function fromHosting(Request $request): bool
    {
        $ip = ClientIp::of($request);

        return config('analytics.hosting_networks.enabled') && ClientIp::isPublic($ip) && $this->networks->isHosting($ip);
    }

    /**
     * Global Privacy Control: the visitor's browser asks not to be tracked.
     */
    public function optedOut(Request $request): bool
    {
        return config('analytics.respect_gpc') && $request->header('Sec-GPC') === '1';
    }

    /**
     * Admin and Elder accounts manage the site; their visits would skew the figures.
     */
    public function isStaff(?User $user): bool
    {
        return config('analytics.exclude_staff') && (bool) $user?->canManageRoles();
    }

    /**
     * Pages loaded in advance by the browser (hovering a link, speculation rules), which the visitor may never see.
     */
    public function isPrefetch(Request $request): bool
    {
        $purpose = strtolower($request->header('Sec-Purpose', '') . $request->header('Purpose', '') . $request->header('X-Moz', ''));

        return str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender');
    }

    private function routePages(): array
    {
        if ($this->routePages === null) {
            $this->routePages = [];

            foreach (config('analytics.pages') as $key => $page) {
                foreach ($page['routes'] as $route) {
                    $this->routePages[$route] = $key;
                }
            }
        }

        return $this->routePages;
    }

    /**
     * Id of the study or event a details page shows: the route parameter, bound to its model or not.
     */
    private function subjectId(Request $request, ?string $parameter): ?int
    {
        $value = $parameter ? $request->route($parameter) : null;

        if ($value instanceof Model) {
            $value = $value->getKey();
        }

        return is_numeric($value) ? (int) $value : null;
    }
}
