<?php

namespace App\Support\Analytics;

use App\Models\Order;
use App\Models\Setting;
use App\Models\Visit;
use App\Models\VisitEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Anonymous visit tracking: one visit per browsing session (30 minutes without activity starts a new one),
 * identified by a random cookie. No IP address, name or phone number is stored. Everything is switched in Paramètres.
 */
class VisitTracker
{
    public const SESSION_KEY = 'mk_visit_id';

    public const COOKIE = 'mk_vid';

    public static function enabled(Request $request): bool
    {
        if (! (bool) Setting::get('analytics_enabled')) {
            return false;
        }

        if ((bool) Setting::get('analytics_respect_dnt') && ($request->header('DNT') === '1' || $request->header('Sec-GPC') === '1')) {
            return false;
        }

        return ! UserAgent::isBot($request->userAgent()) && ! ($request->user()?->canAccessAdmin() ?? false);
    }

    /**
     * The visit this request belongs to, created on the first page of a session.
     */
    public static function current(Request $request, bool $create = true): ?Visit
    {
        $visit = ($id = $request->session()->get(self::SESSION_KEY)) ? Visit::query()->find($id) : null;
        $timeout = max(5, (int) Setting::get('analytics_session_minutes'));

        if ($visit && $visit->last_seen_at->lt(now()->subMinutes($timeout))) {
            $visit = null;
        }

        if ($visit || ! $create) {
            return $visit;
        }

        $key = (string) $request->cookie(self::COOKIE);
        $returning = $key !== '';

        if (! $returning) {
            $key = Str::random(32);
        }

        Cookie::queue(Cookie::make(self::COOKIE, $key, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'lax'));

        $referrer = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
        $referrer = is_string($referrer) && ! Str::endsWith($referrer, (string) parse_url(url('/'), PHP_URL_HOST)) ? Str::limit($referrer, 120, '') : null;
        $agent = $request->userAgent();

        $visit = Visit::query()->create([
            'visitor_key' => hash('sha256', $key.config('app.key')),
            'is_returning' => $returning,
            'started_at' => now(),
            'last_seen_at' => now(),
            'landing_path' => self::path($request),
            'referrer_host' => $referrer,
            'source' => UserAgent::source($referrer, $request->query('utm_source'), $request->query('utm_medium')),
            'utm_source' => self::clean($request->query('utm_source'), 80),
            'utm_medium' => self::clean($request->query('utm_medium'), 80),
            'utm_campaign' => self::clean($request->query('utm_campaign'), 120),
            'device' => UserAgent::device($agent),
            'browser' => UserAgent::browser($agent),
            'os' => UserAgent::os($agent),
            'country' => self::country($request),
            'city' => self::place($request, 'CF-IPCity', 'X-City'),
            'region' => self::place($request, 'CF-Region', 'X-Region'),
        ]);

        $request->session()->put(self::SESSION_KEY, $visit->id);

        return $visit;
    }

    public static function record(Visit $visit, string $type, ?string $subject = null, ?int $value = null, ?string $path = null): void
    {
        if (! array_key_exists($type, VisitEvent::TYPES)) {
            return;
        }

        VisitEvent::query()->create([
            'visit_id' => $visit->id,
            'type' => $type,
            'path' => $path,
            'subject' => self::clean($subject, 160),
            'value' => $value,
            'created_at' => now(),
        ]);

        $visit->forceFill([
            'last_seen_at' => now(),
            'pages_count' => $visit->pages_count + ($type === 'page_view' ? 1 : 0),
            'events_count' => $visit->events_count + ($type === 'page_view' ? 0 : 1),
        ])->save();
    }

    /**
     * Records an event for the visitor of this request, if tracking is on. Never breaks the shop: a tracking failure is swallowed.
     */
    public static function event(Request $request, string $type, ?string $subject = null, ?int $value = null): void
    {
        rescue(function () use ($request, $type, $subject, $value): void {
            if (! self::enabled($request) || ! $request->hasSession()) {
                return;
            }

            if ($visit = self::current($request)) {
                self::record($visit, $type, $subject, $value, self::path($request));
            }
        }, report: true);
    }

    public static function purchase(Request $request, Order $order): void
    {
        rescue(function () use ($request, $order): void {
            if (! self::enabled($request) || ! $request->hasSession() || ! ($visit = self::current($request))) {
                return;
            }

            self::record($visit, 'purchase', $order->number, (int) round((float) $order->total), self::path($request));
            $visit->forceFill(['order_id' => $order->id, 'order_total' => $order->total])->save();
        }, report: true);
    }

    public static function path(Request $request): string
    {
        return Str::limit('/'.ltrim($request->path(), '/'), 255, '');
    }

    private static function clean(mixed $value, int $max): ?string
    {
        $value = trim(strip_tags((string) $value));

        return $value === '' ? null : Str::limit($value, $max, '');
    }

    /**
     * Approximate place (city or region) from the CDN header when the host provides it; empty otherwise.
     * It comes from the visitor's connection and never asks the browser for its position, so nothing is shown to the visitor.
     */
    private static function place(Request $request, string ...$headers): ?string
    {
        foreach ($headers as $header) {
            $value = trim(strip_tags(rawurldecode((string) $request->header($header))));

            if ($value !== '' && mb_check_encoding($value, 'UTF-8') && preg_match('/^[\p{L}\p{M}\s\'’.\-]{2,80}$/u', $value)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Country from the CDN header when the host provides it (Cloudflare…); empty otherwise.
     */
    private static function country(Request $request): ?string
    {
        $code = strtoupper((string) ($request->header('CF-IPCountry') ?: $request->header('X-Country-Code')));

        return preg_match('/^[A-Z]{2}$/', $code) && $code !== 'XX' ? $code : null;
    }
}
