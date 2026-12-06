<?php

declare(strict_types=1);

namespace App\Domains\Search\Models;

use App\Domains\Search\Enums\SearchArea;
use Database\Factories\SearchedTermFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * How often a term was searched in an area on one day, and how many results the last search of
 * it found. It tells the owner what people look for and do not find. It says nothing of who
 * searched: no account, no address (DECISIONS: search terms).
 */
#[Fillable(['term', 'area', 'results_count', 'searched_on', 'count'])]
#[Table(name: 'search_terms')]
#[UseFactory(SearchedTermFactory::class)]
final class SearchedTerm extends Model
{
    /** @use HasFactory<SearchedTermFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'area' => SearchArea::class,
            'results_count' => 'integer',
            'searched_on' => 'immutable_date',
            'count' => 'integer',
        ];
    }
}
