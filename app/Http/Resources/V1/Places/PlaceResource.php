<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Places;

use App\Domains\Media\Models\Media;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\Places\Models\PlaceOffer;
use App\Domains\Places\Support\PlaceRelations;
use App\Http\Resources\V1\Favorites\FavoriteMark;
use App\Http\Resources\V1\Geography\LocationFields;
use App\Http\Resources\V1\Media\MediaResource;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A place as residents see it. Its phone and WhatsApp are shown directly and its location is
 * exact: they are a business's public number and address, not a person's (DECISIONS 128). Nothing
 * here is the owner's account: no id, name, email or number of theirs. A place's own page also
 * carries the items grouped under their headings in the owner's order and the offers running
 * now; a row of a list carries `has_offers` only.
 *
 * @property Place $resource
 */
final class PlaceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return self::fields($this->resource, CarbonImmutable::now());
    }

    /**
     * @return array<string, mixed>
     */
    public static function fields(Place $place, CarbonImmutable $now): array
    {
        // A place answered alone (after a create, an edit or a move) has nothing loaded yet: read
        // what a row of a list reads, so "has an offer" means one running now, as in the list.
        $place->loadMissing(PlaceRelations::listed($now));

        $logo = $place->getFirstMedia(Place::LOGO);
        $cover = $place->getFirstMedia(Place::COVER);
        $whatsapp = $place->whatsapp;
        // Only the `nearest` order computes it.
        $distance = $place->getAttributes()['distance_m'] ?? null;

        return [
            'id' => $place->id,
            'is_favorite' => FavoriteMark::of($place),
            // The owner's account, for blocking and reporting it; null while nobody owns the place.
            'owner_id' => $place->user_id,
            'name' => $place->name,
            'description' => $place->description,
            'category' => self::category($place->category),
            'district' => ['id' => $place->district_id, 'name' => $place->district?->name],
            'address_note' => $place->address_note,
            'location' => LocationFields::of($place->location, exact: true),
            ...(is_numeric($distance) ? ['distance_m' => (int) $distance] : []),
            'phone' => $place->phone?->e164(),
            'whatsapp' => $whatsapp?->e164(),
            'whatsapp_url' => $whatsapp instanceof PhoneNumber ? 'https://wa.me/'.ltrim($whatsapp->e164(), '+') : null,
            'delivers' => $place->delivers,
            'logo' => $logo instanceof Media ? MediaResource::fields($logo) : null,
            'cover' => $cover instanceof Media ? MediaResource::fields($cover) : null,
            'photos' => MediaResource::listOf($place, Place::PHOTOS),
            'opening' => OpeningFields::of($place, $now),
            'hours' => OpeningFields::week($place),
            'has_offers' => $place->offers->isNotEmpty(),
            // Nobody owns it yet: its real owner may claim it (POST /places/{id}/claim).
            'claimable' => ! $place->hasOwner(),
            'published_at' => $place->published_at?->toIso8601ZuluString(),
            ...($place->relationLoaded('items') ? [
                'items' => self::groupedItems($place),
                'offers' => array_values($place->offers->map(fn (PlaceOffer $offer): array => PlaceOfferResource::fields($offer))->all()),
            ] : []),
        ];
    }

    /**
     * @return array{id: string, slug: string, name: string, icon: string, parent: array{id: string, slug: string, name: string}|null}|null
     */
    private static function category(?PlaceCategory $category): ?array
    {
        if (! $category instanceof PlaceCategory) {
            return null;
        }

        $parent = $category->parent;

        return [
            'id' => $category->id,
            'slug' => $category->slug,
            'name' => $category->name,
            'icon' => $category->icon,
            'parent' => $parent instanceof PlaceCategory ? ['id' => $parent->id, 'slug' => $parent->slug, 'name' => $parent->name] : null,
        ];
    }

    /**
     * The items under their headings, headings and items both in the owner's order: a heading
     * comes where its first item is. Items with no heading are one group whose `section` is null.
     *
     * @return list<array{section: string|null, items: list<array<string, mixed>>}>
     */
    private static function groupedItems(Place $place): array
    {
        $groups = [];

        foreach ($place->items as $item) {
            $key = $item->section ?? '';
            $groups[$key] ??= ['section' => $item->section, 'items' => []];
            $groups[$key]['items'][] = PlaceItemResource::fields($item);
        }

        return array_values($groups);
    }
}
