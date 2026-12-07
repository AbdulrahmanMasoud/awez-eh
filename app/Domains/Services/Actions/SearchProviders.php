<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Support\ProviderRating;
use App\Domains\Services\Support\ProviderRelations;
use App\Support\Search\FoundRows;
use App\Support\Search\SearchTerm;
use App\Support\Search\TextSearch;
use Illuminate\Database\Eloquent\Builder;

/**
 * The best published craftsmen for a term, for the search of everything at once (GET
 * /api/v1/search), with how many match in all. Through Scout (invariant 6); only published rows
 * are read, whatever the engine answered (invariant 9). Craftsmen who match equally well come
 * the best rated first, as in their list.
 */
final readonly class SearchProviders
{
    public function __construct(private TextSearch $textSearch, private ProviderRating $rating) {}

    /**
     * @return FoundRows<Provider>
     */
    public function handle(SearchTerm $term, int $limit, ?User $viewer = null): FoundRows
    {
        $hits = $this->textSearch->hits(Provider::class, $term, $limit, fn (Builder $found): Builder => $found
            ->orderByRaw(ProviderRating::SCORE_SQL.' desc', $this->rating->scoreBindings()));

        return FoundRows::inOrder($hits, Provider::query()->published()->notBlockedBy($viewer)->foundBy($hits)->with(ProviderRelations::SHOWN)->get());
    }
}
