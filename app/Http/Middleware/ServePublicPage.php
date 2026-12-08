<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public pages (share pages, indexes, the sitemap): written in Arabic whatever the visitor's
 * browser prefers, with no session and no cookie, and cacheable for a few minutes by browsers
 * and link-preview crawlers when they answer 200 (or a share page's 301 to the website).
 */
final class ServePublicPage
{
    /** A page, and a share page's redirect to the website: kept a few minutes, never for good. */
    private const array CACHEABLE = [Response::HTTP_OK, Response::HTTP_MOVED_PERMANENTLY];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale(Config::string('app.locale'));

        $response = $next($request);

        if (in_array($response->getStatusCode(), self::CACHEABLE, true)) {
            $response->headers->set('Cache-Control', 'public, max-age='.Config::integer('awez.web.page_cache_seconds'));
        }

        return $response;
    }
}
