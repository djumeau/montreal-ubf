<?php

namespace App\Support\Analytics;

use GeoIp2\Database\Reader;
use GeoIp2\Exception\AddressNotFoundException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Approximate place from the local MaxMind GeoLite2 City database (storage/app/geoip/GeoLite2-City.mmdb).
 * Read on this server: no address is sent anywhere. Without the file, places are simply unknown.
 *
 * This product includes GeoLite2 data created by MaxMind, available from https://www.maxmind.com.
 */
class MaxMindGeoLocator implements GeoLocator
{
    private ?Reader $reader = null;
    private bool $unavailable = false; // Missing or unreadable database: not tried again for this request

    public function __construct(private readonly string $database)
    {
    }

    public function locate(string $ip): ?GeoLocation
    {
        if (!ClientIp::isPublic($ip) || !$reader = $this->reader()) {
            return null;
        }

        try {
            $record = $reader->city($ip);
        } catch (AddressNotFoundException) {
            return null;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        // Country of the connection; the country where the network is registered when that's all there is
        $countryCode = $record->country->isoCode ?? $record->registeredCountry->isoCode;

        if (!$countryCode) {
            return null;
        }

        $region = $record->mostSpecificSubdivision;

        return new GeoLocation(
            countryCode: $countryCode,
            regionCode: (string) $region->isoCode,
            regionName: (string) $region->name,
            cityName: (string) $record->city->name,
        );
    }

    private function reader(): ?Reader
    {
        if ($this->reader || $this->unavailable) {
            return $this->reader;
        }

        if (!is_file($this->database)) {
            $this->unavailable = true;
            Log::warning("Analytics: GeoLite2 database not found at {$this->database}; locations are unknown until it is added.");

            return null;
        }

        try {
            return $this->reader = new Reader($this->database);
        } catch (Throwable $exception) {
            $this->unavailable = true;
            report($exception);

            return null;
        }
    }
}
