<?php

declare(strict_types=1);

namespace App\Domains\Search\Enums;

/**
 * Where a resident searched: everything at once (the home screen), or one kind's list.
 */
enum SearchArea: string
{
    case All = 'all';
    case Properties = 'properties';
    case Providers = 'providers';
    case Places = 'places';
    case UsedItems = 'used_items';
    /** The public feed of open requests (GET /requests/open): never in the search of everything. */
    case Requests = 'requests';
}
