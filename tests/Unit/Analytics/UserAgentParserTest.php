<?php

namespace Tests\Unit\Analytics;

use App\Support\Analytics\UserAgentParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UserAgentParserTest extends TestCase
{
    public static function userAgents(): array
    {
        return [
            'Chrome on Windows' => [
                'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                'Chrome', 'Windows', 'desktop',
            ],
            'Edge on Windows' => [
                'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0',
                'Edge', 'Windows', 'desktop',
            ],
            'Firefox on Linux' => [
                'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0',
                'Firefox', 'Linux', 'desktop',
            ],
            'Safari on macOS' => [
                'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15',
                'Safari', 'macOS', 'desktop',
            ],
            'Safari on iPhone' => [
                'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
                'Safari', 'iOS', 'mobile',
            ],
            'Chrome on iPad' => [
                'Mozilla/5.0 (iPad; CPU OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/131.0.6778.73 Mobile/15E148 Safari/604.1',
                'Chrome', 'iOS', 'tablet',
            ],
            'Samsung Internet on an Android phone' => [
                'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0.0.0 Mobile Safari/537.36',
                'Samsung Internet', 'Android', 'mobile',
            ],
            'Chrome on an Android tablet' => [
                'Mozilla/5.0 (Linux; Android 14; SM-X710) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                'Chrome', 'Android', 'tablet',
            ],
            'Opera on Windows' => [
                'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36 OPR/115.0.0.0',
                'Opera', 'Windows', 'desktop',
            ],
            'Chrome on a Chromebook' => [
                'Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                'Chrome', 'ChromeOS', 'desktop',
            ],
            'Unknown' => ['SomethingElse/1.0', 'Other', 'Other', 'desktop'],
            'Missing' => [null, 'Other', 'Other', 'desktop'],
        ];
    }

    #[DataProvider('userAgents')]
    public function test_finds_browser_system_and_device(?string $userAgent, string $browser, string $os, string $device): void
    {
        $this->assertSame(
            ['browser' => $browser, 'os' => $os, 'device_type' => $device],
            UserAgentParser::parse($userAgent),
        );
    }
}
