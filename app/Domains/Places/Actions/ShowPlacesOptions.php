<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Geography\Actions\ListDistrictOptions;
use App\Domains\Places\Models\PlaceCategory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * What the app offers when looking for a place or adding one: the active categories as a tree,
 * with both names and their icons, and the districts. Cached until an admin changes a category or
 * a district (PlacesServiceProvider forgets it).
 */
final readonly class ShowPlacesOptions
{
    public const string CACHE_KEY = 'places:options';

    public function __construct(private ListDistrictOptions $listDistrictOptions) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        /** @var array<string, mixed> */
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => [
            'categories' => PlaceCategory::query()
                ->whereNull('parent_id')
                ->where('is_active', true)
                ->with(['children' => fn (HasMany $children): HasMany => $children->where('is_active', true)->orderBy('sort_order')->orderBy('id')])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (PlaceCategory $category): array => [
                    ...$this->fields($category),
                    'children' => array_values($category->children->map($this->fields(...))->all()),
                ])
                ->values()
                ->all(),
            'districts' => $this->listDistrictOptions->handle(),
        ]);
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array{id: string, slug: string, name_ar: string, name_en: string, icon: string}
     */
    private function fields(PlaceCategory $category): array
    {
        return [
            'id' => $category->id,
            'slug' => $category->slug,
            'name_ar' => $category->name_ar,
            'name_en' => $category->name_en,
            'icon' => $category->icon,
        ];
    }
}
