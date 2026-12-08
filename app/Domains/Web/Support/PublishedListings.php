<?php

declare(strict_types=1);

namespace App\Domains\Web\Support;

use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Enums\PropertyPurpose;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use App\Domains\Web\Enums\IndexSection;
use App\Domains\Web\Enums\ShareKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The queries behind every public page: published rows only (invariant 9), with what the page
 * reads loaded with them. Nothing here loads a listing's owner.
 */
final class PublishedListings
{
    /**
     * @return Builder<covariant Model>
     */
    public static function of(ShareKind $kind): Builder
    {
        return match ($kind) {
            ShareKind::Property => Property::query()->published()->with(['district', 'media']),
            ShareKind::Provider => Provider::query()->published()->with(['district', 'media', 'trades']),
            ShareKind::Place => Place::query()->published()->with(['district', 'media', 'category']),
            ShareKind::UsedItem => UsedItem::query()->published()->with(['district', 'media']),
        };
    }

    /**
     * @return Builder<covariant Model>
     */
    public static function in(IndexSection $section): Builder
    {
        $query = self::of($section->kind());

        return match ($section) {
            IndexSection::PropertiesForRent => $query->where('purpose', PropertyPurpose::Rent),
            IndexSection::PropertiesForSale => $query->where('purpose', PropertyPurpose::Sale),
            default => $query,
        };
    }

    /**
     * Whether the listing is published, without loading it or what its page reads.
     */
    public static function has(ShareKind $kind, string $id): bool
    {
        return self::of($kind)->whereKey($id)->exists();
    }

    public static function find(ShareKind $kind, string $id): Property|Provider|Place|UsedItem|null
    {
        $listing = self::of($kind)->whereKey($id)->first();

        return $listing instanceof Property || $listing instanceof Provider || $listing instanceof Place || $listing instanceof UsedItem
            ? $listing
            : null;
    }
}
