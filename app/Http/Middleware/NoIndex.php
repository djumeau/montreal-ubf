<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the response out of search results: adds "X-Robots-Tag: noindex", the HTTP header form of
 * <meta name="robots" content="noindex"> for responses that aren't HTML pages.
 * On every JSON API response (the "api" group in bootstrap/app.php): raw JSON is for partner sites, not for search
 * results; Google reads the events from the JSON-LD of the event pages instead (see docs/SEO.md).
 * Not robots.txt's "Disallow: /api/": it stops crawling, so Google never sees this header, and a blocked address can
 * still be listed (without a description) when another site links to it.
 */
class NoIndex
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
