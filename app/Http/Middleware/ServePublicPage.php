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
 * and link-preview crawlers when they answer 200.
 */
final class ServePublicPage
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale(Config::string('app.locale'));

        $response = $next($request);

        if ($response->getStatusCode() === Response::HTTP_OK) {
            $response->headers->set('Cache-Control', 'public, max-age='.Config::integer('awez.web.page_cache_seconds'));
        }

        return $response;
    }
}
