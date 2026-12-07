<?php

declare(strict_types=1);

namespace App\Domains\Web\Jobs;

use App\Domains\Web\Actions\BuildSitemap;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Builds `sitemap.xml` again, on a schedule. Running it twice only writes the same file twice
 * (invariant 7).
 */
final class RefreshSitemap implements ShouldQueue
{
    use Queueable;

    public function handle(BuildSitemap $buildSitemap): void
    {
        $buildSitemap->handle();
    }
}
