<?php

namespace App\Support\Analytics;

/**
 * Whether an IP address belongs to a hosting company or cloud (MaxMindNetworkLookup; a fake one in tests).
 * People browse from home, mobile and office networks; scripts and scrapers run on rented servers.
 */
interface NetworkLookup
{
    /**
     * False for private or reserved addresses, addresses that aren't found, or when the lookup isn't possible.
     * Never throws.
     */
    public function isHosting(string $ip): bool;
}
