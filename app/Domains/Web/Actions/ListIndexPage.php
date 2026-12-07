<?php

declare(strict_types=1);

namespace App\Domains\Web\Actions;

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use App\Domains\Web\Data\IndexPage;
use App\Domains\Web\Enums\IndexSection;
use App\Domains\Web\Support\ActiveCity;
use App\Domains\Web\Support\ListingWords;
use App\Domains\Web\Support\PublishedListings;
use App\Domains\Web\Support\ShareLinks;
use Illuminate\Support\Facades\Config;

/**
 * One page of a public index (step 4.0): the published listings of a section, in the city or in
 * one of its districts, newest first. Nothing for a district the city does not have.
 */
final readonly class ListIndexPage
{
    public function handle(IndexSection $section, ?string $districtSlug, int $page): ?IndexPage
    {
        $city = ActiveCity::find();

        if (! $city instanceof City) {
            return null;
        }

        $districts = $city->districts()->orderBy('sort_order')->orderBy('id')->get();
        $district = $districtSlug === null ? null : $districts->firstWhere('slug', $districtSlug);

        if ($districtSlug !== null && ! $district instanceof District) {
            return null;
        }

        $page = max(1, $page);
        $size = Config::integer('awez.web.index_page_size');

        // One more than a page holds: whether there is a next page, without counting them all.
        $query = PublishedListings::in($section)->where('city_id', $city->id);

        if ($district instanceof District) {
            $query->where('district_id', $district->id);
        }

        $listings = $query
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->offset(($page - 1) * $size)
            ->limit($size + 1)
            ->get();

        $items = [];

        foreach ($listings->take($size) as $listing) {
            if ($listing instanceof Property || $listing instanceof Provider || $listing instanceof Place || $listing instanceof UsedItem) {
                $items[] = [
                    'title' => ListingWords::title($listing),
                    'headline' => ListingWords::headline($listing),
                    'district' => $listing->district?->name,
                    'url' => ShareLinks::page($section->kind(), $listing->id),
                    'thumb' => ListingWords::thumb($listing),
                ];
            }
        }

        $where = $district instanceof District ? $district->name.' - '.$city->name : $city->name;
        $title = (string) __('web.index_title', ['section' => $section->label(), 'where' => $where]);

        return new IndexPage(
            section: $section,
            title: $page > 1 ? $title.' - '.__('web.page', ['page' => $page]) : $title,
            description: (string) __("web.section_descriptions.{$section->value}", ['where' => $where]),
            url: ShareLinks::index($section, $district?->slug, $page),
            page: $page,
            items: $items,
            districts: array_values($districts->map(fn (District $each): array => [
                'name' => $each->name,
                'url' => ShareLinks::index($section, $each->slug),
                'current' => $district instanceof District && $each->is($district),
            ])->all()),
            previousUrl: $page > 1 ? ShareLinks::index($section, $district?->slug, $page - 1) : null,
            nextUrl: $listings->count() > $size ? ShareLinks::index($section, $district?->slug, $page + 1) : null,
        );
    }
}
