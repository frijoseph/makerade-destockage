<?php

namespace App\Support\Analytics;

/**
 * Reads the browser's User-Agent into a device type, a browser and a system, and spots robots.
 */
class UserAgent
{
    public static function isBot(?string $agent): bool
    {
        $agent = (string) $agent;

        return $agent === '' || (bool) preg_match('/bot|crawl|spider|slurp|facebookexternalhit|facebot|preview|lighthouse|pingdom|uptime|monitor|curl|wget|python|httpclient|headless|phantom|scrapy|go-http|java\//i', $agent);
    }

    public static function device(?string $agent): string
    {
        $agent = (string) $agent;

        if (preg_match('/ipad|tablet|kindle|silk|(android(?!.*mobile))/i', $agent)) {
            return 'tablet';
        }

        return preg_match('/mobi|iphone|ipod|android|windows phone|opera mini/i', $agent) ? 'mobile' : 'desktop';
    }

    public static function browser(?string $agent): string
    {
        $agent = (string) $agent;

        return match (true) {
            (bool) preg_match('/edg(e|a|ios)?\//i', $agent) => 'Edge',
            (bool) preg_match('/opr\/|opera/i', $agent) => 'Opera',
            (bool) preg_match('/samsungbrowser/i', $agent) => 'Samsung Internet',
            (bool) preg_match('/firefox|fxios/i', $agent) => 'Firefox',
            (bool) preg_match('/chrome|crios/i', $agent) => 'Chrome',
            (bool) preg_match('/safari/i', $agent) => 'Safari',
            default => 'Autre',
        };
    }

    public static function os(?string $agent): string
    {
        $agent = (string) $agent;

        return match (true) {
            (bool) preg_match('/windows/i', $agent) => 'Windows',
            (bool) preg_match('/iphone|ipad|ipod/i', $agent) => 'iOS',
            (bool) preg_match('/android/i', $agent) => 'Android',
            (bool) preg_match('/mac os|macintosh/i', $agent) => 'macOS',
            (bool) preg_match('/linux|cros/i', $agent) => 'Linux',
            default => 'Autre',
        };
    }

    /**
     * Where the visit comes from, as a key of Visit::SOURCES.
     */
    public static function source(?string $referrerHost, ?string $utmSource, ?string $utmMedium): string
    {
        $medium = mb_strtolower((string) $utmMedium);
        $referrer = mb_strtolower((string) $referrerHost);
        $utm = mb_strtolower((string) $utmSource);

        if (in_array($medium, ['email', 'mail', 'sms', 'whatsapp'], true) || str_contains($referrer, 'whatsapp') || $referrer === 'wa.me' || $utm === 'whatsapp') {
            return 'email';
        }

        if ($medium !== '' || $utm !== '') {
            return in_array($medium, ['social', 'social-media'], true) ? 'social' : 'campaign';
        }

        return match (true) {
            $referrer === '' => 'direct',
            (bool) preg_match('/(^|\.)(google|bing|yahoo|duckduckgo|ecosia|yandex|qwant|baidu)\./', $referrer) => 'search',
            (bool) preg_match('/(^|\.)(facebook|fb|instagram|tiktok|twitter|x|t|linkedin|pinterest|youtube|snapchat|lnkd)\.(com|me|co|in)$/', $referrer) => 'social',
            default => 'other',
        };
    }
}
