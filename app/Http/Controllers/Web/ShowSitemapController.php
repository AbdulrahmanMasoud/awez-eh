<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Web\Actions\BuildSitemap;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * `sitemap.xml`, as the scheduled job last built it.
 */
final class ShowSitemapController extends Controller
{
    public function __invoke(BuildSitemap $buildSitemap): Response
    {
        return response($buildSitemap->cached())->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
