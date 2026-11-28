<?php

namespace App\Support\Analytics;

use Illuminate\Http\Request;

/**
 * The visitor's IP address, used in memory only (location lookup and the day's visitor key), never stored.
 * The site isn't behind a proxy, so this is the connection's own address: forwarded headers are not trusted.
 */
class ClientIp
{
    /**
     * The request's IP address; in local development, the ANALYTICS_TEST_IP set in .env (Herd serves from 127.0.0.1).
     */
    public static function of(Request $request): ?string
    {
        return config('analytics.test_ip') ?: $request->ip();
    }

    /**
     * Whether the address can have a location: not private (192.168.x.x, 10.x.x.x...) nor reserved (127.0.0.1, ::1...).
     */
    public static function isPublic(?string $ip): bool
    {
        return $ip !== null
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
