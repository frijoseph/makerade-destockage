<?php

namespace App\Http\Middleware;

use App\Support\Analytics\VisitTracker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counts the shop's pages seen by real visitors (not the back office, robots, files or background calls).
 */
class TrackVisit
{
    /**
     * @var list<string>
     */
    private const SKIPPED = ['admin', 'admin/*', 'up', 'sitemap.xml', 'robots.txt', 'manifest.webmanifest', 'pwa/*', 'offline', 'push/*', 't', 'commande/*', 'account/*'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET') || $request->ajax() || $request->prefetch() || $response->getStatusCode() !== 200 || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html') || $request->is(self::SKIPPED)) {
            return $response;
        }

        rescue(function () use ($request): void {
            if (! VisitTracker::enabled($request) || ! ($visit = VisitTracker::current($request))) {
                return;
            }

            $path = VisitTracker::path($request);
            VisitTracker::record($visit, 'page_view', null, null, $path);

            match ($request->route()?->getName()) {
                'product' => VisitTracker::record($visit, 'product_view', (string) $request->route('slug'), null, $path),
                'shop' => filled($request->query('q')) ? VisitTracker::record($visit, 'search', mb_strtolower(trim((string) $request->query('q'))), null, $path) : null,
                default => null,
            };
        }, report: true);

        return $response;
    }
}
