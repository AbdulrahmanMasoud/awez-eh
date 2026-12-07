<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Web\Support\ShareLinks;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * `robots.txt`: the public pages are open to crawlers, the API, the admin panel, the webhooks
 * and the API docs are not, and the sitemap is named by its whole address.
 */
final class ShowRobotsController extends Controller
{
    public function __invoke(): Response
    {
        $lines = [
            'User-agent: *',
            'Disallow: /api/',
            'Disallow: /admin',
            'Disallow: /webhooks/',
            'Disallow: /docs',
            '',
            'Sitemap: '.ShareLinks::sitemap(),
        ];

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
