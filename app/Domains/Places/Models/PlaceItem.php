<?php

declare(strict_types=1);

namespace App\Domains\Places\Models;

use App\Domains\Media\Concerns\InteractsWithMediaCollections;
use App\Domains\Media\Contracts\HasMediaCollections;
use App\Domains\Media\Settings\MediaSettings;
use App\Domains\Places\Policies\PlaceItemPolicy;
use App\Support\Casts\MoneyCast;
use Database\Factories\PlaceItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A dish on a menu or a product on a shelf. A price may be missing ("ask in the shop").
 */
#[Fillable(['name', 'description', 'section', 'price', 'is_available', 'sort_order'])]
#[UseFactory(PlaceItemFactory::class)]
#[UsePolicy(PlaceItemPolicy::class)]
final class PlaceItem extends Model implements HasMediaCollections
{
    /** @use HasFactory<PlaceItemFactory> */
    use HasFactory;

    use HasUuids;
    use InteractsWithMediaCollections;

    public const string PHOTO = 'photo';

    /**
     * @return BelongsTo<Place, $this>
     */
    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    /**
     * A place is searched by its items' names, so its search text follows them.
     */
    protected static function booted(): void
    {
        self::saved(static function (self $item): void {
            if ($item->wasRecentlyCreated || $item->wasChanged('name')) {
                $item->place()->first()?->syncSearchText();
            }
        });

        self::deleted(static function (self $item): void {
            $item->place()->first()?->syncSearchText();
        });
    }

    public function registerMediaCollections(): void
    {
        $this->addImageCollection(self::PHOTO)->singleFile();
    }

    protected function collectionLimits(MediaSettings $settings): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => MoneyCast::class,
            'is_available' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
