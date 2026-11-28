<?php

namespace App\Support\Analytics;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Cookieless visitor key: the same browser on the same connection gets the same key all day, a new one the next day.
 * It's a keyed hash (HMAC) of the IP address and user agent with a random salt made each day: yesterday's salt is
 * deleted, so keys of different days can't be linked, and the IP address can't be worked out from a key.
 *
 * Approximate by nature: people sharing a network and browser count as one, and the same person on two devices as two.
 */
class VisitorKey
{
    /**
     * 16 hex characters, e.g. "3f9a0c4be1d27788".
     */
    public function for(Request $request): string
    {
        $ip = ClientIp::of($request) ?? '';
        $userAgent = (string) $request->userAgent();

        return substr(hash_hmac('sha256', "visitor|{$ip}|{$userAgent}", $this->salt()), 0, 16);
    }

    /**
     * Keyed hash of an IP address alone, for remembering its location today without keeping the address.
     */
    public function hashIp(string $ip): string
    {
        return hash_hmac('sha256', "ip|{$ip}", $this->salt());
    }

    /**
     * Today's salt (Montreal date): made by the first request of the day, which also deletes yesterday's.
     */
    public function salt(): string
    {
        $today = now(config('analytics.timezone'));
        $key = 'analytics:salt:' . $today->toDateString();

        if ($this->store()->add($key, bin2hex(random_bytes(32)), $today->copy()->endOfDay()->addHour())) {
            $this->store()->forget('analytics:salt:' . $today->copy()->subDay()->toDateString());
        }

        // Never hash without a salt: the caller skips recording instead (it catches everything)
        return $this->store()->get($key) ?? throw new RuntimeException('Analytics: the visitor salt could not be stored.');
    }

    private function store(): Repository
    {
        return Cache::store(config('analytics.cache_store'));
    }
}
