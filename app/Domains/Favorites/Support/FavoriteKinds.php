<?php

declare(strict_types=1);

namespace App\Domains\Favorites\Support;

use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Contracts\ModeratedContent;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use Illuminate\Database\Eloquent\Model;

/**
 * What a resident can save, by the short names the table's CHECK lists (the morph map's).
 */
final class FavoriteKinds
{
    /** @var array<string, class-string<Model&ModeratedContent>> */
    public const array MODELS = [
        'property' => Property::class,
        'provider' => Provider::class,
        'place' => Place::class,
        'used_item' => UsedItem::class,
    ];

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return array_keys(self::MODELS);
    }

    /**
     * @return (Model&ModeratedContent)|null
     */
    public static function find(string $type, string $id): ?Model
    {
        $model = self::MODELS[$type] ?? null;

        return $model === null ? null : $model::query()->find($id);
    }
}
