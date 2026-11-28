<?php

namespace App\Support\Analytics;

/**
 * Finds the approximate place of an IP address (MaxMindGeoLocator; a fake one in tests).
 */
interface GeoLocator
{
    /**
     * Null for private or reserved addresses, addresses that aren't found, or when the lookup isn't possible.
     * Never throws.
     */
    public function locate(string $ip): ?GeoLocation;
}
