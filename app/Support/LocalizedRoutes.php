<?php

namespace App\Support;

use Illuminate\Routing\Route;

/**
 * Pages with an English and a French address (config/localized-routes.php: English route name => French route name).
 * Used to set the language from the address (SetLocale), to send the language switch to the same page in the other
 * language, and to tell search engines where that other version is (hreflang, see the seo component).
 */
class LocalizedRoutes
{
    public const LOCALES = ['en_CA', 'fr_CA'];

    /**
     * Language of a listed route: en_CA for an English name, fr_CA for a French one; null for a route that isn't listed.
     */
    public static function locale(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        $pairs = self::pairs();

        return match (true) {
            array_key_exists($name, $pairs) => 'en_CA',
            in_array($name, $pairs, true) => 'fr_CA',
            default => null,
        };
    }

    /**
     * Name of the route of the same page in a language: "about" or "apropos" gives "apropos" for fr_CA and "about"
     * for en_CA. Null for a route that isn't listed.
     */
    public static function nameIn(?string $name, string $locale): ?string
    {
        $pairs = self::pairs();

        [$english, $french] = match (self::locale($name)) {
            'en_CA' => [$name, $pairs[$name]],
            'fr_CA' => [array_search($name, $pairs, true), $name],
            default => [null, null],
        };

        return $locale === 'fr_CA' ? $french : $english;
    }

    /**
     * Address of a page in a language, with the same parameters (e.g. the event) and query string (e.g. a search):
     * /evenements/3?page=2 gives /events/3?page=2 for en_CA. Null for a route that isn't listed.
     */
    public static function url(?Route $route, string $locale, array $query = []): ?string
    {
        $name = self::nameIn($route?->getName(), $locale);

        return $name ? route($name, array_merge($route->parameters(), $query)) : null;
    }

    /**
     * English name => French name of each page with two addresses.
     */
    public static function pairs(): array
    {
        return config('localized-routes.pairs', []);
    }
}
