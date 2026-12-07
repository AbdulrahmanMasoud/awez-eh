<?php

declare(strict_types=1);

namespace App\Support\Search;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Laravel\Scout\Builder as ScoutBuilder;
use Laravel\Scout\EngineManager;
use LogicException;

/**
 * Every text search of the app, through Laravel Scout and nothing else (invariant 6): whichever
 * engine `scout.driver` names answers with keys in its order of relevance and a total. The lists
 * then read those rows with their own queries, so they keep their filters, sorts and cursors
 * with any engine.
 */
final readonly class TextSearch
{
    public function __construct(private EngineManager $engines) {}

    /**
     * The best matches of a term among a model's searchable rows.
     *
     * The filters narrow the search inside engines that search the database (ours, Scout's
     * `database`); an engine with an index of its own ignores them when it answers keys, so the
     * caller applies them again to the rows it reads.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @param  (Closure(Builder<TModel>): mixed)|null  $filters
     */
    public function hits(string $model, SearchTerm $term, int $limit, ?Closure $filters = null): SearchHits
    {
        if ($term->isEmpty()) {
            return SearchHits::none();
        }

        if (! method_exists($model, 'search')) {
            throw new LogicException("[{$model}] is not searchable.");
        }

        /** @var ScoutBuilder<TModel> $builder */
        $builder = $model::search($term->text());
        $builder->take($limit);

        if ($filters instanceof Closure) {
            $builder->query($filters);
        }

        $engine = $this->engines->engine();
        $raw = $builder->raw();

        /** @var list<string> $keys */
        $keys = $engine->mapIds($raw)->map(static fn (mixed $key): string => is_scalar($key) ? (string) $key : '')->values()->all();

        return new SearchHits($keys, max((int) $engine->getTotalCount($raw), count($keys)));
    }
}
