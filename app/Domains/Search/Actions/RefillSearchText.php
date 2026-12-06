<?php

declare(strict_types=1);

namespace App\Domains\Search\Actions;

use App\Domains\Search\Support\SearchableModels;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Recomputes `search_text` for every row of every searchable model, by each model's own rule
 * (HasSearchText), a chunk at a time. Only rows whose text differs are written, so running it
 * again, or after it was interrupted, changes nothing more.
 */
final readonly class RefillSearchText
{
    private const int CHUNK = 500;

    /**
     * @return array<class-string<Model>, array{rows: int, changed: int}>
     */
    public function handle(): array
    {
        $done = [];

        foreach (SearchableModels::ALL as $model) {
            $rows = 0;
            $changed = 0;

            $model::query()->withoutGlobalScopes()->chunkById(self::CHUNK, function (Collection $models) use (&$rows, &$changed): void {
                foreach ($models as $row) {
                    $rows++;
                    $changed += $row->syncSearchText() ? 1 : 0;
                }
            });

            $done[$model] = ['rows' => $rows, 'changed' => $changed];
        }

        return $done;
    }
}
