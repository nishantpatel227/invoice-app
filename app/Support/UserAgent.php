<?php

namespace App\Support;

/** Turns a user-agent string into "Chrome on macOS" for people to read. Good enough, not exhaustive. */
class UserAgent
{
    public static function describe(?string $ua): array
    {
        $ua = (string) $ua;

        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS') => 'Firefox',
            str_contains($ua, 'CriOS') || str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            $ua === '' => 'Unknown browser',
            default => 'Browser',
        };

        $os = match (true) {
            (bool) preg_match('/iPhone|iPod/', $ua) => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        $mobile = in_array($os, ['iPhone', 'Android'], true) || str_contains($ua, 'Mobile');

        return [
            'label' => $os ? "{$browser} on {$os}" : $browser,
            'browser' => $browser,
            'os' => $os,
            'type' => $os === 'iPad' ? 'tablet' : ($mobile ? 'phone' : 'desktop'),
        ];
    }
}
