<?php

declare(strict_types=1);

namespace App\Support\Search;

use App\Support\Text\HasSearchText;
use Illuminate\Database\Eloquent\Model;
use Laravel\Scout\Searchable;

/**
 * A model residents search by its `search_text` (HasSearchText), through Laravel Scout: what
 * any engine indexes is that one normalized text, so every engine searches the same words
 * (invariant 6). The model says which rows may be found, twice: shouldBeSearchable() for engines
 * that keep an index, and LimitsSearch for the engine that searches the table.
 *
 * @phpstan-require-extends Model
 *
 * @phpstan-require-implements LimitsSearch
 */
trait SearchableText
{
    use HasSearchText;
    use Searchable;

    /**
     * @return array{search_text: string}
     */
    public function toSearchableArray(): array
    {
        $text = $this->getAttribute(TrigramEngine::COLUMN);

        return [TrigramEngine::COLUMN => is_string($text) ? $text : ''];
    }
}
