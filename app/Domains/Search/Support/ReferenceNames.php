<?php

declare(strict_types=1);

namespace App\Domains\Search\Support;

use App\Domains\Places\Actions\ShowPlacesOptions;
use App\Domains\Search\Enums\SuggestionType;
use App\Domains\Services\Actions\ShowServicesOptions;
use App\Support\Text\SearchText;

/**
 * The names search offers before content: the active trades, the active categories of places
 * and the districts, in both languages. Read from the options each domain already keeps in the
 * cache until an admin changes one, so offering them costs no query.
 */
final readonly class ReferenceNames
{
    public function __construct(private ShowServicesOptions $servicesOptions, private ShowPlacesOptions $placesOptions) {}

    /**
     * @return list<ReferenceName>
     */
    public function trades(): array
    {
        return $this->named(SuggestionType::Trade, $this->rows($this->servicesOptions->handle()['trades'] ?? []));
    }

    /**
     * Parents and their children, as one list.
     *
     * @return list<ReferenceName>
     */
    public function placeCategories(): array
    {
        $rows = [];

        foreach ($this->rows($this->placesOptions->handle()['categories'] ?? []) as $category) {
            $children = $this->rows($category['children'] ?? []);
            unset($category['children']);
            $rows = [...$rows, $category, ...$children];
        }

        return $this->named(SuggestionType::PlaceCategory, $rows);
    }

    /**
     * @return list<ReferenceName>
     */
    public function districts(): array
    {
        return $this->named(SuggestionType::District, $this->rows($this->placesOptions->handle()['districts'] ?? []));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<ReferenceName>
     */
    private function named(SuggestionType $type, array $rows): array
    {
        $names = [];

        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            $nameAr = $row['name_ar'] ?? null;
            $nameEn = $row['name_en'] ?? null;

            if (is_string($id) && is_string($nameAr) && is_string($nameEn)) {
                $names[] = new ReferenceName($type, $id, $nameAr, $nameEn, $row, SearchText::allWords($nameAr, $nameEn));
            }
        }

        return $names;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(mixed $rows): array
    {
        $kept = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row)) {
                /** @var array<string, mixed> $row */
                $kept[] = $row;
            }
        }

        return $kept;
    }
}
