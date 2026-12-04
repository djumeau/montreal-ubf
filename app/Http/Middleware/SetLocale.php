<?php

namespace App\Http\Middleware;

use App\Support\LocalizedRoutes;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public const COOKIE_MINUTES = 43200; // 30 days

    /**
     * Set the language of the request.
     *
     * A page with an English and a French address (config/localized-routes.php) is shown in the language of its
     * address, so search engines, which send no cookie, find both versions; the visitor's choice is then remembered
     * in the "locale" cookie. Any other page follows that cookie, else the app's default language. The French home
     * page "/" sends a visitor who chose English to "/en".
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $cookie = Cookie::get('locale');
        $cookie = in_array($cookie, LocalizedRoutes::LOCALES, true) ? $cookie : null;

        $routeName = $request->route()?->getName();

        // "/" is the address people type and the one most links use: a visitor who chose English goes on to "/en".
        // Search engines send no cookie, so they still find the French home page at "/"
        if ($routeName === 'home' && $cookie === 'en_CA' && $request->isMethod('GET')) {
            return redirect()->route('home.en', $request->query());
        }

        $routeLocale = LocalizedRoutes::locale($routeName);

        App::setLocale($routeLocale ?? $cookie ?? config('app.locale'));

        // Following an English or a French address is a choice of language: the pages with one address follow it
        if ($routeLocale && $routeLocale !== $cookie) {
            Cookie::queue('locale', $routeLocale, self::COOKIE_MINUTES);
        }

        return $next($request);
    }
}
