<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Places;

use App\Domains\Media\Models\Media;
use App\Domains\Places\Models\PlaceItem;
use App\Http\Resources\V1\Media\MediaResource;
use Brick\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A dish on a menu or a product on a shelf. A missing price means "ask in the shop".
 *
 * @property PlaceItem $resource
 */
final class PlaceItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return self::fields($this->resource);
    }

    /**
     * @return array<string, mixed>
     */
    public static function fields(PlaceItem $item): array
    {
        $price = $item->price;
        $photo = $item->getFirstMedia(PlaceItem::PHOTO);

        return [
            'id' => $item->id,
            'name' => $item->name,
            'description' => $item->description,
            'section' => $item->section,
            // Pounds and piasters as a decimal string, never a float (invariant 3).
            'price' => $price instanceof Money ? ['amount' => (string) $price->getAmount(), 'currency' => $price->getCurrency()->getCurrencyCode()] : null,
            'is_available' => $item->is_available,
            'photo' => $photo instanceof Media ? MediaResource::fields($photo) : null,
        ];
    }
}
