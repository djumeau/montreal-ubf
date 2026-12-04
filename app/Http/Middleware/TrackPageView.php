<?php

namespace App\Http\Middleware;

use App\Support\Analytics\AnalyticsRecorder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Public page views (config/analytics.php "pages"), counted in two steps so that only pages really seen in a browser count:
 * 1. here, a counted page gets a small script just before </body>, holding the view's token (AnalyticsRecorder::pendingView);
 * 2. once the page has loaded and stayed visible config('analytics.confirm_seconds') seconds, the script sends the token
 *    to POST /analytics/view (PageViewSignalController), which writes the row (AnalyticsRecorder::confirmView).
 */
class TrackPageView
{
    public function __construct(private readonly AnalyticsRecorder $recorder)
    {
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($token = $this->recorder->pendingView($request, $response)) {
            $this->addSignal($response, $token);
        }

        return $response;
    }

    /**
     * The script, before the page's last </body>. Errors are only logged: the page is sent as it is.
     */
    private function addSignal(Response $response, string $token): void
    {
        try {
            $content = $response->getContent();
            $position = is_string($content) ? strripos($content, '</body>') : false;

            if ($position === false) {
                return;
            }

            $script = view('analytics.page-view-signal', [
                'token' => $token,
                'url' => route('analytics.view'),
                'seconds' => config('analytics.confirm_seconds'),
            ])->render();

            $response->setContent(substr_replace($content, $script, $position, 0));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
