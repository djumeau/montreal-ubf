<?php

namespace App\Support\Analytics;

use GeoIp2\Database\Reader;
use GeoIp2\Exception\AddressNotFoundException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Who runs the network of an address, from the local MaxMind GeoLite2 ASN database (storage/app/geoip/GeoLite2-ASN.mmdb):
 * its network number (ASN, e.g. 16509 for Amazon) and owner's name. Hosting networks are listed in
 * config('analytics.hosting_networks'). Read on this server: no address is sent anywhere. Without the file, nothing
 * counts as hosting (visits are counted as before).
 *
 * This product includes GeoLite2 data created by MaxMind, available from https://www.maxmind.com.
 */
class MaxMindNetworkLookup implements NetworkLookup
{
    private ?Reader $reader = null;
    private bool $unavailable = false; // Missing or unreadable database: not tried again for this request

    public function __construct(private readonly string $database)
    {
    }

    public function isHosting(string $ip): bool
    {
        if (!ClientIp::isPublic($ip) || !$reader = $this->reader()) {
            return false;
        }

        try {
            $network = $reader->asn($ip);
        } catch (AddressNotFoundException) {
            return false;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        $pattern = config('analytics.hosting_networks.names');

        return in_array($network->autonomousSystemNumber, config('analytics.hosting_networks.asns'), true)
            || ($pattern && preg_match('/' . $pattern . '/i', (string) $network->autonomousSystemOrganization) === 1);
    }

    private function reader(): ?Reader
    {
        if ($this->reader || $this->unavailable) {
            return $this->reader;
        }

        if (!is_file($this->database)) {
            $this->unavailable = true;
            Log::warning("Analytics: GeoLite2 ASN database not found at {$this->database}; visits from data centres are counted until it is added.");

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
