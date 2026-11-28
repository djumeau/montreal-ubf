<?php

namespace App\Http\Middleware;

use App\Support\Analytics\AnalyticsRecorder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackPageView
{
    public function __construct(private readonly AnalyticsRecorder $recorder)
    {
    }

    /**
     * Nothing happens on the way in: the page is shown as usual.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /**
     * Counts the public page view (config/analytics.php "pages") once the response has been sent to the browser,
     * so the visitor doesn't wait for it. Errors are only logged (see AnalyticsRecorder).
     */
    public function terminate(Request $request, Response $response): void
    {
        $this->recorder->pageView($request, $response);
    }
}
