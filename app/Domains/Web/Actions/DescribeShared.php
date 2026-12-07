<?php

declare(strict_types=1);

namespace App\Domains\Web\Actions;

use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Support\MediaConversions;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Support\ProviderRating;
use App\Domains\Web\Data\SharePage;
use App\Domains\Web\Enums\ShareKind;
use App\Domains\Web\Support\ListingWords;
use App\Domains\Web\Support\PublishedListings;
use App\Domains\Web\Support\ShareLinks;
use Illuminate\Support\Str;

/**
 * What a share page and a share link say about one listing (step 4.0), or nothing when it is
 * not published: a draft, a listing under review or one taken down has no public page, not even
 * for its owner. Built from the fields the API already shows a guest; a brokered property
 * names the platform and never reads its owner (invariant 2).
 */
final readonly class DescribeShared
{
    private const int SUMMARY_LENGTH = 200;

    private const int MAX_PHOTOS = 8;

    public function handle(ShareKind $kind, string $id): ?SharePage
    {
        // PostgreSQL refuses a key that is not a UUID: such an address is simply not found.
        $listing = Str::isUuid($id) ? PublishedListings::find($kind, $id) : null;

        if ($listing === null) {
            return null;
        }

        $title = ListingWords::title($listing);
        $headline = ListingWords::headline($listing);
        $district = $listing->district?->name;
        $description = trim((string) match (true) {
            $listing instanceof Provider => $listing->bio,
            default => $listing->description,
        });
        $url = ShareLinks::page($kind, $listing->id);

        return new SharePage(
            kind: $kind,
            id: $listing->id,
            title: $title,
            headline: $headline,
            district: $district,
            description: $description,
            summary: $this->summary($headline, $district, $description),
            by: $listing instanceof Property && $listing->brokered ? (string) __('web.by_platform') : null,
            facts: $this->facts($listing),
            photos: $this->photos($listing),
            imageUrl: ListingWords::firstWith($listing, MediaConversions::SHARE)?->conversionUrl(MediaConversions::SHARE) ?? ShareLinks::defaultImage(),
            url: $url,
            appUrl: ShareLinks::inApp($kind, $listing->id),
            text: implode("\n", array_filter([
                $title,
                implode(' · ', array_filter([$headline, $district], is_string(...))),
                (string) __('web.share_text'),
                $url,
            ], fn (string $line): bool => $line !== '')),
        );
    }

    /** One line for link previews: the price and the district, then the start of the description. */
    private function summary(?string $headline, ?string $district, string $description): string
    {
        $lead = implode(' · ', array_filter([$headline, $district], is_string(...)));
        $text = (string) preg_replace('/\s+/u', ' ', $description);

        return Str::limit(trim($lead.($lead !== '' && $text !== '' ? ' — ' : '').$text), self::SUMMARY_LENGTH);
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function facts(Property|Provider|Place|UsedItem $listing): array
    {
        $number = fn (?int $value): ?string => $value === null ? null : (string) $value;
        $yes = fn (bool $is): ?string => $is ? (string) __('web.yes') : null;

        $facts = match (true) {
            $listing instanceof Property => [
                'type' => __("real_estate.types.{$listing->type->value}").' '.__("real_estate.purposes.{$listing->purpose->value}"),
                'area' => (string) __('web.square_meters', ['count' => number_format($listing->area_m2)]),
                'bedrooms' => $number($listing->bedrooms),
                'bathrooms' => $number($listing->bathrooms),
                'floor' => $number($listing->floor),
                'finishing' => $listing->finishing === null ? null : (string) __("real_estate.finishings.{$listing->finishing->value}"),
                'furnished' => $yes($listing->furnished),
            ],
            $listing instanceof Provider => [
                'experience' => $listing->years_experience === null ? null : (string) __('web.years', ['count' => $listing->years_experience]),
                'rating' => $listing->rating_count > 0
                    ? (string) __('web.rating', ['average' => ProviderRating::average($listing->rating_sum, $listing->rating_count), 'count' => $listing->rating_count])
                    : null,
                'jobs_done' => $listing->jobs_done > 0 ? (string) $listing->jobs_done : null,
                'verified' => $yes($listing->isVerified()),
            ],
            $listing instanceof Place => [
                'address' => $listing->address_note,
                'phone' => $listing->phone?->national(),
                'delivers' => $yes($listing->delivers),
            ],
            $listing instanceof UsedItem => [
                'category' => $listing->category->label(),
                'condition' => $listing->condition->label(),
            ],
        };

        $shown = [];

        foreach ($facts as $name => $value) {
            if ($value !== null && $value !== '') {
                $shown[] = ['label' => (string) __("web.facts.{$name}"), 'value' => $value];
            }
        }

        return $shown;
    }

    /**
     * The large WebP of each photo that has one, the preview's photo first.
     *
     * @return list<array{url: string, width: int|null, height: int|null}>
     */
    private function photos(Property|Provider|Place|UsedItem $listing): array
    {
        $photos = [];

        foreach ($listing->shareCollections() as $collection) {
            foreach ($listing->getMedia($collection) as $media) {
                $url = $media instanceof Media ? $media->conversionUrl(MediaConversions::LARGE) : null;

                if ($media instanceof Media && $url !== null && count($photos) < self::MAX_PHOTOS) {
                    $photos[] = ['url' => $url, 'width' => $media->width, 'height' => $media->height];
                }
            }
        }

        return $photos;
    }
}
