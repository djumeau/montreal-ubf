<?php

namespace App\Support\Analytics;

use App\Models\AnalyticsPageView;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Writes the analytics rows. Never throws: a failure is reported to the log and the visitor sees nothing of it.
 */
class AnalyticsRecorder
{
    public function __construct(
        private readonly TrackingEligibility $eligibility,
        private readonly VisitorKey $visitorKey,
        private readonly LocationResolver $locations,
    ) {
    }

    /**
     * Record a public page view, if the request and its response count (see TrackingEligibility).
     */
    public function pageView(Request $request, Response $response): void
    {
        try {
            if (!$this->eligibility->visitor($request) || !$page = $this->eligibility->page($request, $response)) {
                return;
            }

            AnalyticsPageView::create([
                'page_key' => $page['key'],
                'route_name' => $page['route'],
                'path' => self::path($request),
                'subject_id' => $page['subject_id'],
                'locale' => app()->getLocale(),
            ] + $this->visitorDetails($request));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * What every analytics row says about the visit: when (Montreal date), who (the day's visitor key, signed in or not),
     * from where (other site, approximate place) and with what (browser, system, device). No IP address.
     */
    public function visitorDetails(Request $request): array
    {
        $now = now();

        return [
            'occurred_at' => $now,
            'occurred_on' => $now->copy()->setTimezone(config('analytics.timezone'))->toDateString(),
            'visitor_key' => $this->visitorKey->for($request),
            'referrer_domain' => self::referrerDomain($request),
            'is_authenticated' => $request->user() !== null,
            'location_id' => $this->locations->idFor(ClientIp::of($request)),
        ] + UserAgentParser::parse($request->userAgent());
    }

    /**
     * Path without its query string, so search terms, campaign tags or anything personal in a link isn't kept:
     * "/etudes-bibliques/12?utm_source=x" -> "/etudes-bibliques/12".
     */
    public static function path(Request $request): string
    {
        return mb_substr('/' . ltrim($request->path(), '/'), 0, 255);
    }

    /**
     * Only the domain of the page the visitor came from, and only when it is another site: "https://www.google.com/search?q=..."
     * -> "www.google.com". Links within the site, and visits without a referrer (typed, bookmarked), give null.
     */
    public static function referrerDomain(Request $request): ?string
    {
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);

        if (!is_string($host) || $host === '') {
            return null;
        }

        $host = strtolower($host);

        return $host === strtolower($request->getHost()) ? null : mb_substr($host, 0, 191);
    }
}
