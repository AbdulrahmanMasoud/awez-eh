<?php

declare(strict_types=1);

namespace App\Domains\Search\Actions;

use App\Domains\Search\Support\SearchableModels;
use App\Support\Search\SearchVocabulary;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

/**
 * Recomputes `search_text` for every row of every searchable model, by each model's own rule
 * (HasSearchText), a chunk at a time. Only rows whose text differs are written, so running it
 * again, or after it was interrupted, changes nothing more. The words search knows follow: every
 * text's words are made known, and words no text holds any more are forgotten.
 */
final readonly class RefillSearchText
{
    private const int CHUNK = 500;

    public function __construct(private SearchVocabulary $vocabulary) {}

    /**
     * @return array<class-string<Model>, array{rows: int, changed: int}>
     */
    public function handle(): array
    {
        $began = Date::now();
        $done = [];
        $known = [];

        foreach (SearchableModels::ALL as $model) {
            $rows = 0;
            $changed = 0;

            $model::query()->withoutGlobalScopes()->chunkById(self::CHUNK, function (Collection $models) use (&$rows, &$changed, &$known): void {
                $texts = [];

                foreach ($models as $row) {
                    $rows++;
                    $changed += $row->syncSearchText() ? 1 : 0;
                    $text = $row->getAttribute('search_text');
                    $texts[] = is_string($text) ? $text : '';
                }

                $this->vocabulary->remember(...$texts);

                foreach (SearchVocabulary::words(...$texts) as $word) {
                    $known[$word] = true;
                }
            });

            $done[$model] = ['rows' => $rows, 'changed' => $changed];
        }

        $this->vocabulary->keepOnly(array_map(strval(...), array_keys($known)), $began);

        return $done;
    }
}
