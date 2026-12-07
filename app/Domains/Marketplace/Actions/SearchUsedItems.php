<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Marketplace\Support\UsedItemRelations;
use App\Support\Search\FoundRows;
use App\Support\Search\SearchTerm;
use App\Support\Search\TextSearch;

/**
 * The best published used items for a term, for the search of everything at once (GET
 * /api/v1/search), with how many match in all. Through Scout (invariant 6); only published rows
 * are read, whatever the engine answered (invariant 9).
 */
final readonly class SearchUsedItems
{
    public function __construct(private TextSearch $textSearch) {}

    /**
     * @return FoundRows<UsedItem>
     */
    public function handle(SearchTerm $term, int $limit, ?User $viewer = null): FoundRows
    {
        $hits = $this->textSearch->hits(UsedItem::class, $term, $limit);

        return FoundRows::inOrder($hits, UsedItem::query()->published()->notBlockedBy($viewer)->foundBy($hits)->with(UsedItemRelations::SHOWN)->get());
    }
}
