<?php

declare(strict_types=1);

namespace App\Support\Search;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Laravel\Scout\Builder;
use Laravel\Scout\Engines\Engine;

/**
 * The Scout engine `pgtrgm`: typo-tolerant search in PostgreSQL itself, over a model's
 * normalized `search_text` column and its GIN trigram index (DECISIONS 38 and 39). There is no
 * index to keep beside the table, so update, delete and flush do nothing.
 *
 * - Each word of the term is compared with the text's words (`strict_word_similarity`). A row
 *   matches a word when they are at least as similar as the threshold; `%>>` asks that, and the
 *   index answers it.
 * - The rows found are those that match the most words of the term: all of them when any row
 *   does, else the next best. A resident who adds a word narrows the search, and a word nobody
 *   wrote does not empty it.
 * - They are ranked by the sum of the words' similarities, then by any order the query callback
 *   or the Scout builder set (a model's own default order), then the newest first.
 * - Scout's `where`, `whereIn`, `whereNotIn` and query callback are applied in the same query,
 *   as Scout's own database engine applies them, and so is the model's LimitsSearch.
 *
 * @phpstan-type TrigramResults array{keys: list<string>, total: int}
 */
final class TrigramEngine extends Engine
{
    public const string COLUMN = 'search_text';

    /**
     * For one row: the sum of the words' similarities with its text, and how many of the words
     * match it. Computed once a row, whatever uses them, since a subquery with an aggregate is
     * not written into the query around it. Bindings: the threshold, then the words as an array.
     */
    private const string WORDS_SQL = 'select coalesce(sum(similarity), 0) as search_rank, count(*) filter (where similarity >= ?) as search_matched'
        .' from (select strict_word_similarity(word, search_text) as similarity from unnest(?::text[]) as word) as compared';

    /** pg_trgm's setting behind `%>>`, set for the search's own transaction only. */
    private const string THRESHOLD_SETTING = 'pg_trgm.strict_word_similarity_threshold';

    public function __construct(private readonly float $threshold) {}

    /**
     * @param  EloquentCollection<int, Model>  $models
     */
    public function update($models): void {}

    /**
     * @param  EloquentCollection<int, Model>  $models
     */
    public function delete($models): void {}

    /**
     * @param  Builder<Model>  $builder
     * @return TrigramResults
     */
    public function search(Builder $builder): array
    {
        return $this->find($builder, is_numeric($builder->limit) ? (int) $builder->limit : null, 0);
    }

    /**
     * @param  Builder<Model>  $builder
     * @param  int  $perPage
     * @param  int  $page
     * @return TrigramResults
     */
    public function paginate(Builder $builder, $perPage, $page): array
    {
        $found = $this->find($builder, $perPage, ($page - 1) * $perPage);

        // A page past the end still says how many there are.
        return $found['keys'] === [] && $page > 1
            ? ['keys' => [], 'total' => $this->find($builder, 1, 0)['total']]
            : $found;
    }

    /**
     * @param  TrigramResults  $results
     * @return Collection<int, string>
     */
    public function mapIds($results): Collection
    {
        return new Collection($results['keys']);
    }

    /**
     * @param  Builder<Model>  $builder
     * @param  TrigramResults  $results
     * @param  Model  $model
     * @return EloquentCollection<int, Model>
     */
    public function map(Builder $builder, $results, $model): EloquentCollection
    {
        if ($results['keys'] === [] || ! method_exists($model, 'getScoutModelsByIds')) {
            return $model->newCollection();
        }

        $places = array_flip($results['keys']);
        $place = static fn (Model $found): ?int => is_string($key = $found->getKey()) ? ($places[$key] ?? null) : null;

        /** @var EloquentCollection<int, Model> $models */
        $models = $model->getScoutModelsByIds($builder, $results['keys']);

        return $models
            ->filter(static fn (Model $found): bool => $place($found) !== null)
            ->sortBy(static fn (Model $found): int => $place($found) ?? PHP_INT_MAX)
            ->values();
    }

    /**
     * @param  Builder<Model>  $builder
     * @param  TrigramResults  $results
     * @param  Model  $model
     * @return LazyCollection<int, Model>
     */
    public function lazyMap(Builder $builder, $results, $model): LazyCollection
    {
        return new LazyCollection($this->map($builder, $results, $model)->all());
    }

    /**
     * @param  TrigramResults  $results
     */
    public function getTotalCount($results): int
    {
        return $results['total'];
    }

    /**
     * @param  Model  $model
     */
    public function flush($model): void {}

    /**
     * @param  string  $name
     * @param  array<string, mixed>  $options
     */
    public function createIndex($name, array $options = []): null
    {
        return null;
    }

    /**
     * @param  string  $name
     */
    public function deleteIndex($name): null
    {
        return null;
    }

    /**
     * @param  Builder<Model>  $builder
     * @return TrigramResults
     */
    private function find(Builder $builder, ?int $limit, int $offset): array
    {
        $words = SearchTerm::from($builder->query)->words;

        // Nothing to compare: nothing found, never everything.
        if ($words === []) {
            return ['keys' => [], 'total' => 0];
        }

        $query = $this->ranked($builder, $words);

        if ($limit !== null) {
            $query->limit($limit)->offset($offset);
        }

        $connection = $builder->model->getConnection();

        $rows = $connection->transaction(function () use ($connection, $query): Collection {
            $connection->select('select set_config(?, ?, true)', [self::THRESHOLD_SETTING, (string) $this->threshold]);

            return $query->get();
        });

        $keys = [];
        $total = 0;

        foreach ($rows as $row) {
            $key = $row->search_key ?? null;

            // Rows that match fewer words than the best ones are left out.
            if (! is_string($key) || $row->search_matched !== $row->search_best) {
                break;
            }

            $keys[] = $key;
            $total = is_numeric($row->search_total) ? (int) $row->search_total : 0;
        }

        return ['keys' => $keys, 'total' => $total];
    }

    /**
     * One row per match: its key, how many words it matches, the best any row matches, how many
     * rows match as many, in the search's order.
     *
     * @param  Builder<Model>  $builder
     * @param  list<string>  $words
     */
    private function ranked(Builder $builder, array $words): QueryBuilder
    {
        $model = $builder->model;
        $query = $this->searchable($builder);

        // The index answers each word; a row needs one of them.
        $query->where(function (EloquentBuilder $any) use ($words): void {
            foreach ($words as $word) {
                $any->orWhereRaw(self::COLUMN.' %>> ?', [$word]);
            }
        });

        $key = $model->qualifyColumn($this->keyName($model));
        $base = $query->toBase();
        $ordered = $base->orders ?? [];

        // Words are letters and digits only (SearchText), so they need no quoting in the array.
        $base
            ->joinLateral(self::WORDS_SQL, 'search_words')
            ->addBinding([$this->threshold, '{'.implode(',', $words).'}'], 'join')
            ->select(["{$key} as search_key"])
            ->selectRaw('search_words.search_matched as search_matched')
            ->selectRaw('max(search_words.search_matched) over () as search_best')
            ->selectRaw('count(*) over (partition by search_words.search_matched) as search_total');

        // The search's order comes first; what the callback ordered by stays behind it, with its bindings.
        $base->orders = [
            ['column' => 'search_words.search_matched', 'direction' => 'desc'],
            ['column' => 'search_words.search_rank', 'direction' => 'desc'],
            ...$ordered,
        ];

        foreach ($builder->orders as $order) {
            if (is_array($order) && is_string($order['column'] ?? null)) {
                $base->orderBy($model->qualifyColumn($order['column']), ($order['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc');
            }
        }

        return $base->orderByDesc($key);
    }

    /**
     * The rows a search may return, narrowed as the Scout builder asks.
     *
     * @param  Builder<Model>  $builder
     * @return EloquentBuilder<Model>
     */
    private function searchable(Builder $builder): EloquentBuilder
    {
        $model = $builder->model;
        $query = $model->newQuery();

        if ($model instanceof LimitsSearch) {
            $model->limitSearch($query);
        }

        foreach ($builder->wheres as $where) {
            if (is_array($where) && is_string($where['field'] ?? null) && is_string($where['operator'] ?? null)) {
                $query->where($model->qualifyColumn($where['field']), $where['operator'], $where['value'] ?? null);
            }
        }

        foreach ($builder->whereIns as $field => $values) {
            $query->whereIn($model->qualifyColumn((string) $field), $values);
        }

        foreach ($builder->whereNotIns as $field => $values) {
            $query->whereNotIn($model->qualifyColumn((string) $field), $values);
        }

        if ($builder->queryCallback !== null) {
            ($builder->queryCallback)($query);
        }

        return $query;
    }

    private function keyName(Model $model): string
    {
        $name = method_exists($model, 'getScoutKeyName') ? $model->getScoutKeyName() : null;

        return is_string($name) ? $name : $model->getKeyName();
    }
}
