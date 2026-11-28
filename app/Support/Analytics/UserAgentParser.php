<?php

namespace App\Support\Analytics;

/**
 * Browser family, operating system family and device type from a User-Agent header.
 * Families only (no versions or device models): enough for the reports, and less identifying.
 */
class UserAgentParser
{
    // First match wins: Edge, Opera and Samsung Internet also say "Chrome", Chrome also says "Safari"
    private const BROWSERS = [
        'Edge' => '/\bEdg(e|A|iOS)?\//',
        'Opera' => '/\b(OPR|Opera|OPiOS)\b/',
        'Samsung Internet' => '/\bSamsungBrowser\//',
        'Firefox' => '/\b(Firefox|FxiOS)\//',
        'Chrome' => '/\b(Chrome|CriOS|Chromium)\//',
        'Safari' => '/\bVersion\/[\d.]+.*\bSafari\//',
    ];

    // iPhones and iPads say "like Mac OS X", so iOS comes before macOS
    private const SYSTEMS = [
        'Windows' => '/\bWindows\b/',
        'iOS' => '/\b(iPhone|iPad|iPod)\b/',
        'Android' => '/\bAndroid\b/',
        'ChromeOS' => '/\bCrOS\b/',
        'macOS' => '/\bMac OS X\b|\bMacintosh\b/',
        'Linux' => '/\bLinux\b/',
    ];

    public const DESKTOP = 'desktop';
    public const TABLET = 'tablet';
    public const MOBILE = 'mobile';

    /**
     * @return array{browser: string, os: string, device_type: string}, e.g. ['browser' => 'Firefox', 'os' => 'Android', 'device_type' => 'mobile']
     */
    public static function parse(?string $userAgent): array
    {
        $userAgent = (string) $userAgent;

        return [
            'browser' => self::firstMatch(self::BROWSERS, $userAgent),
            'os' => self::firstMatch(self::SYSTEMS, $userAgent),
            'device_type' => self::deviceType($userAgent),
        ];
    }

    private static function firstMatch(array $patterns, string $userAgent): string
    {
        foreach ($patterns as $name => $pattern) {
            if (preg_match($pattern, $userAgent)) {
                return $name;
            }
        }

        return 'Other';
    }

    /**
     * Tablets: iPads, Android without "Mobile", and anything saying "Tablet". Phones: "Mobi", iPhones and iPods.
     * iPads asking for desktop sites look like a Mac and count as desktop.
     */
    private static function deviceType(string $userAgent): string
    {
        if (preg_match('/\biPad\b|\bTablet\b/i', $userAgent)
            || (preg_match('/\bAndroid\b/', $userAgent) && !preg_match('/\bMobile\b/', $userAgent))) {
            return self::TABLET;
        }

        if (preg_match('/Mobi|\biPhone\b|\biPod\b/', $userAgent)) {
            return self::MOBILE;
        }

        return self::DESKTOP;
    }
}
