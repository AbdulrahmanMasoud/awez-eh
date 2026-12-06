<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Models\Concerns;

use App\Domains\Moderation\Enums\ContentStatus;
use App\Support\Search\LimitsSearch;
use App\Support\Search\RanksSearchHits;
use App\Support\Search\SearchableText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Moderated content in search: only published rows are ever found (invariant 9), whichever
 * engine searches.
 *
 * @phpstan-require-extends Model
 *
 * @phpstan-require-implements LimitsSearch
 */
trait FoundWhenPublished
{
    use RanksSearchHits;
    use SearchableText;

    public function shouldBeSearchable(): bool
    {
        return $this->getAttribute('status') === ContentStatus::Published;
    }

    /**
     * @param  Builder<covariant Model>  $query
     */
    public function limitSearch(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), ContentStatus::Published);
    }
}
