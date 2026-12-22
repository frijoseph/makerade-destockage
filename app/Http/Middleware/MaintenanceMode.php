<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the "back soon" page to visitors while the shop is in maintenance.
 * The back office, signed-in staff and visitors who entered the access password keep the normal site.
 */
class MaintenanceMode
{
    public const SESSION_KEY = 'maintenance_unlocked';

    /**
     * @var list<string>
     */
    private const OPEN = ['admin', 'admin/*', 'up', 'acces-maintenance'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Setting::get('maintenance_enabled') || $request->is(self::OPEN) || $request->user()?->canAccessAdmin()) {
            return $next($request);
        }

        $password = (string) Setting::get('maintenance_password');

        if ($password !== '' && hash_equals(self::token($password), (string) $request->session()->get(self::SESSION_KEY))) {
            return $next($request);
        }

        return response()
            ->view('pages.maintenance', ['canUnlock' => $password !== ''], 503)
            ->header('Retry-After', '3600')
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Proof of access tied to the current password, so changing the password locks everyone out again.
     */
    public static function token(string $password): string
    {
        return hash_hmac('sha256', $password, (string) config('app.key'));
    }
}
