<?php

declare(strict_types=1);

namespace App\Support\Text;

use App\Support\Search\SearchVocabulary;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Keeps a `search_text` column with the model's searchable words: its searchable attributes and
 * what it says of its relations (a craftsman's trades, a place's items), normalized and without
 * short words (invariant 6, SearchText). Search matches against this column, never the raw text,
 * and knows its words (SearchVocabulary).
 *
 * @phpstan-require-extends Model
 */
trait HasSearchText
{
    /**
     * The attributes whose text residents search, in the order they are joined.
     *
     * @return list<string>
     */
    abstract protected function searchableAttributes(): array;

    /**
     * Text from the model's relations that residents search it by, read from the database, for a
     * new model too (a place knows its category before it is saved). Whoever changes those
     * relations afterwards calls syncSearchText().
     *
     * @return list<string>
     */
    protected function searchableRelatedTexts(): array
    {
        return [];
    }

    /**
     * Attributes that are not searched themselves but decide the related texts (a place's
     * category): the search text follows them too.
     *
     * @return list<string>
     */
    protected function searchTextFollows(): array
    {
        return [];
    }

    /**
     * Recomputes `search_text` and writes it alone when it differs, without events or
     * `updated_at`: the text follows other changes, it is not a change of its own. Running it
     * again changes nothing.
     */
    public function syncSearchText(): bool
    {
        $text = $this->searchText();

        if ($text === $this->getAttribute('search_text')) {
            return false;
        }

        $this->newQueryWithoutScopes()->whereKey($this->getKey())->toBase()->update(['search_text' => $text]);
        $this->setAttribute('search_text', $text);
        $this->syncOriginalAttribute('search_text');
        new SearchVocabulary()->remember($text);

        return true;
    }

    protected static function bootHasSearchText(): void
    {
        static::saving(static function (self $model): void {
            if ($model->exists && ! $model->isDirty([...$model->searchableAttributes(), ...$model->searchTextFollows()])) {
                return;
            }

            $text = $model->searchText();
            $model->setAttribute('search_text', $text);

            // Search finds rows by the words it knows: a new text's words are made known, in the
            // save's own transaction when it has one.
            if ($model->isDirty('search_text')) {
                new SearchVocabulary()->remember($text);
            }
        });
    }

    private function searchText(): string
    {
        $texts = array_map(function (string $attribute): string {
            $value = $this->getAttribute($attribute);

            return match (true) {
                $value === null => '',
                is_string($value) => $value,
                default => throw new LogicException("[{$attribute}] is searchable, so it must be text."),
            };
        }, $this->searchableAttributes());

        return SearchText::of(...$texts, ...$this->searchableRelatedTexts());
    }
}
