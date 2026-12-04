<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Support\LocalizedRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Route;
use Throwable;

class SwitchLanguageController extends Controller
{
    // @desc Switch the application language (en_CA or fr_CA), then go back to the page: to its address in that
    //       language when it has one (the header links there directly; this covers pages opened before that)
    // @route GET /language/{locale}
    public function setLocale(Request $request, string $locale): RedirectResponse
    {
        // Back to a page of this site only: the previous page comes from the browser's Referer header, which another
        // site could set to send visitors anywhere through this link
        $previous = url()->previous();
        $previous = str_starts_with($previous, $request->getSchemeAndHttpHost() . '/') || $previous === $request->getSchemeAndHttpHost()
            ? $previous
            : route('home');

        if (!in_array($locale, LocalizedRoutes::LOCALES, true)) {
            return redirect($previous);
        }

        Cookie::queue('locale', $locale, SetLocale::COOKIE_MINUTES);

        return redirect($this->pageIn($previous, $locale) ?? $previous);
    }

    /**
     * Address in a language of a page of this site, or null when that page has only one address or can't be found.
     */
    private function pageIn(string $previous, string $locale): ?string
    {
        try {
            $previousRequest = Request::create($previous);
            $route = Route::getRoutes()->match($previousRequest);
            $route->bind($previousRequest);
        } catch (Throwable) {
            return null;
        }

        return LocalizedRoutes::url($route, $locale, $previousRequest->query());
    }
}
