<?php

namespace App\Support\Analytics;

use App\Models\AnalyticsLocation;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The analytics_locations row of an IP address's approximate place, created the first time the place is seen.
 * Lookups are remembered for a day under the day's salted hash of the address (never the address itself).
 */
class LocationResolver
{
    public function __construct(
        private readonly GeoLocator $geoLocator,
        private readonly VisitorKey $visitorKey,
    ) {
    }

    /**
     * Null when the place is unknown or anything fails: a lookup never stops a page or a download.
     */
    public function idFor(?string $ip): ?int
    {
        if (!ClientIp::isPublic($ip)) {
            return null;
        }

        try {
            $id = Cache::store(config('analytics.cache_store'))->remember(
                'analytics:location:' . $this->visitorKey->hashIp($ip),
                now()->addMinutes(config('analytics.geoip.cache_minutes')),
                fn () => $this->find($ip) ?? 0, // 0: unknown, remembered too so it isn't looked up again
            );

            return $id ?: null;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    private function find(string $ip): ?int
    {
        $place = $this->geoLocator->locate($ip);

        if (!$place) {
            return null;
        }

        return AnalyticsLocation::firstOrCreate(
            [
                'country_code' => $place->countryCode,
                'region_code' => mb_substr($place->regionCode, 0, 10),
                'city_name' => mb_substr($place->cityName, 0, 191),
            ],
            ['region_name' => mb_substr($place->regionName, 0, 191)],
        )->id;
    }
}
