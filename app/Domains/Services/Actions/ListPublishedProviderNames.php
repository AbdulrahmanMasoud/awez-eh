<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Services\Models\Provider;

/**
 * The names of published craftsmen, the most reviewed first, for search to offer while a resident
 * types. Names an admin approved: nothing else of a profile is read.
 */
final readonly class ListPublishedProviderNames
{
    /**
     * @return array<string, string> Names by id.
     */
    public function handle(int $limit): array
    {
        /** @var array<string, string> $names */
        $names = Provider::query()->published()->toBase()
            ->orderByDesc('rating_count')->orderBy('id')
            ->limit($limit)
            ->pluck('display_name', 'id')
            ->all();

        return $names;
    }
}
