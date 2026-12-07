<?php

declare(strict_types=1);

namespace App\Domains\Web\Support;

use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Support\MediaConversions;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * How a published listing is worded on the public pages: its title, the line under it (the
 * price, the trades or the category) and its small photo. Public fields only.
 */
final class ListingWords
{
    private const string SEPARATOR = '، ';

    public static function title(Property|Provider|Place|UsedItem $listing): string
    {
        return match (true) {
            $listing instanceof Provider => $listing->display_name,
            $listing instanceof Place => $listing->name,
            default => $listing->title,
        };
    }

    public static function headline(Property|Provider|Place|UsedItem $listing): ?string
    {
        return match (true) {
            $listing instanceof Property => self::propertyPrice($listing),
            $listing instanceof UsedItem => self::usedItemPrice($listing),
            $listing instanceof Provider => self::trades($listing),
            $listing instanceof Place => $listing->category?->name,
        };
    }

    /** "6,500 جنيه": whole pounds, as listings are priced. */
    public static function price(?Money $price): ?string
    {
        if (! $price instanceof Money) {
            return null;
        }

        return (string) __('web.price', ['amount' => number_format((float) (string) $price->getAmount())]);
    }

    /**
     * The small WebP of the first photo that has one, looking through the listing's share
     * collections in their order.
     */
    public static function thumb(Property|Provider|Place|UsedItem $listing): ?string
    {
        return self::firstWith($listing, MediaConversions::THUMB)?->conversionUrl(MediaConversions::THUMB);
    }

    public static function firstWith(Property|Provider|Place|UsedItem $listing, string $conversion): ?Media
    {
        foreach ($listing->shareCollections() as $collection) {
            foreach ($listing->getMedia($collection) as $media) {
                if ($media instanceof Media && $media->hasGeneratedConversion($conversion)) {
                    return $media;
                }
            }
        }

        return null;
    }

    private static function propertyPrice(Property $property): ?string
    {
        $price = self::price($property->price);

        if ($price === null || $property->rent_period === null) {
            return $price;
        }

        return $price.' / '.__("real_estate.rent_periods.{$property->rent_period->value}");
    }

    private static function usedItemPrice(UsedItem $item): ?string
    {
        $price = self::price($item->price);

        return $price !== null && $item->negotiable ? $price.' · '.__('web.negotiable') : $price;
    }

    /** The craftsman's trades, the main one first. */
    private static function trades(Provider $provider): ?string
    {
        $isPrimary = function (Trade $trade): bool {
            $pivot = $trade->getRelationValue('pivot');

            return $pivot instanceof Pivot && (bool) $pivot->getAttribute('is_primary');
        };

        $names = $provider->trades
            ->sortBy(fn (Trade $trade): array => [$isPrimary($trade) ? 0 : 1, $trade->sort_order, $trade->id])
            ->map(fn (Trade $trade): string => $trade->name)
            ->values()
            ->all();

        return $names === [] ? null : implode(self::SEPARATOR, $names);
    }
}
