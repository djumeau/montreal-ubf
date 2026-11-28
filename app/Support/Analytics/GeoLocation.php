<?php

namespace App\Support\Analytics;

/**
 * An approximate place found for an IP address. Parts that aren't known are ''.
 */
final readonly class GeoLocation
{
    public function __construct(
        public string $countryCode, // e.g. "CA"
        public string $regionCode = '', // e.g. "QC"
        public string $regionName = '', // e.g. "Quebec"
        public string $cityName = '', // e.g. "Montreal"
    ) {
    }
}
