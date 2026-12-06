<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Search\Enums\SearchArea;
use App\Domains\Search\Models\SearchedTerm;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Date;

/**
 * @extends Factory<SearchedTerm>
 */
final class SearchedTermFactory extends Factory
{
    #[\Override]
    protected $model = SearchedTerm::class;

    public function definition(): array
    {
        return [
            'term' => 'سباك '.fake()->unique()->numerify('###'),
            'area' => SearchArea::All,
            'results_count' => 3,
            'searched_on' => Date::now()->toDateString(),
            'count' => 1,
        ];
    }
}
