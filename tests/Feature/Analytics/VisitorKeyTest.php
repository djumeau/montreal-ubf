<?php

namespace Tests\Feature\Analytics;

use App\Support\Analytics\VisitorKey;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class VisitorKeyTest extends TestCase
{
    private VisitorKey $keys;

    protected function setUp(): void
    {
        parent::setUp();

        $this->keys = app(VisitorKey::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function request(string $ip = '203.0.113.10', string $userAgent = 'Mozilla/5.0 Firefox/133.0'): Request
    {
        return Request::create('/', server: ['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $userAgent]);
    }

    public function test_same_browser_and_connection_get_the_same_key_all_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-28 08:00', 'America/Toronto'));
        $morning = $this->keys->for($this->request());

        Carbon::setTestNow(Carbon::parse('2026-11-28 23:30', 'America/Toronto'));
        $evening = $this->keys->for($this->request());

        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $morning);
        $this->assertSame($morning, $evening);
    }

    public function test_another_connection_or_browser_gets_another_key(): void
    {
        $key = $this->keys->for($this->request());

        $this->assertNotSame($key, $this->keys->for($this->request(ip: '203.0.113.11')));
        $this->assertNotSame($key, $this->keys->for($this->request(userAgent: 'Mozilla/5.0 Chrome/131.0')));
    }

    public function test_the_key_changes_the_next_day_and_the_old_salt_is_deleted(): void
    {
        // 11:30 p.m. in Montreal is already the next day in UTC: the day follows Montreal
        Carbon::setTestNow(Carbon::parse('2026-11-28 23:30', 'America/Toronto'));
        $today = $this->keys->for($this->request());

        Carbon::setTestNow(Carbon::parse('2026-11-29 00:30', 'America/Toronto'));
        $tomorrow = $this->keys->for($this->request());

        $this->assertNotSame($today, $tomorrow);
        $this->assertNull(Cache::store(config('analytics.cache_store'))->get('analytics:salt:2026-11-28'));
    }

    public function test_the_ip_hash_is_not_the_ip(): void
    {
        $hash = $this->keys->hashIp('203.0.113.10');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $hash);
        $this->assertSame($hash, $this->keys->hashIp('203.0.113.10'));
        $this->assertNotSame($hash, hash('sha256', '203.0.113.10'));
    }
}
