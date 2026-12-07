<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Media\Models\Media;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\ProviderPrice;
use App\Domains\Services\Models\Trade;
use App\Domains\Services\Support\ProviderRating;
use App\Http\Resources\V1\Favorites\FavoriteMark;
use App\Http\Resources\V1\Geography\LocationFields;
use App\Http\Resources\V1\Media\MediaResource;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A craftsman's profile as residents see it. Where they work from is rounded to about 100 m
 * (DECISIONS 109): the exact pin is for the craftsman and admins only. Nothing here is the
 * account's id, email or number; the number comes from POST /providers/{id}/contact. The images
 * of a verification request never appear: only whether the badge is on.
 *
 * @property Provider $resource
 */
final class ProviderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user('sanctum');

        return self::fields($this->resource, $this->resource->isOwnedBy($viewer instanceof User ? $viewer : null));
    }

    /**
     * @return array<string, mixed>
     */
    public static function fields(Provider $provider, bool $exactLocation): array
    {
        $avatar = $provider->getFirstMedia(Provider::AVATAR);

        return [
            'id' => $provider->id,
            'is_favorite' => FavoriteMark::of($provider),
            // The craftsman's account, for blocking and reporting it.
            'user_id' => $provider->user_id,
            'display_name' => $provider->display_name,
            'bio' => $provider->bio,
            'trades' => self::trades($provider),
            'prices' => array_values($provider->prices->map(fn (ProviderPrice $price): array => [
                'id' => $price->id,
                'label' => $price->label,
                'price_from' => self::money($price->price_from),
                'price_to' => self::money($price->price_to),
                'unit' => $price->unit->value,
            ])->all()),
            'district' => ['id' => $provider->district_id, 'name' => $provider->district?->name],
            'location' => LocationFields::of($provider->location, $exactLocation),
            'service_radius_km' => intdiv($provider->service_radius_m, 1000),
            'years_experience' => $provider->years_experience,
            'is_available' => $provider->is_available,
            'verified' => $provider->isVerified(),
            'rating' => [
                'average' => ProviderRating::average($provider->rating_sum, $provider->rating_count),
                'count' => $provider->rating_count,
            ],
            'jobs_done' => $provider->jobs_done,
            // `verified`, `quick_reply`, `many_jobs`, `top_rated`: earned, never set by hand.
            'badges' => $provider->badgeNames(),
            'avatar' => $avatar instanceof Media ? MediaResource::fields($avatar) : null,
            'work_photos' => MediaResource::listOf($provider, Provider::WORK),
            'member_since' => $provider->user?->created_at?->toDateString(),
            'published_at' => $provider->published_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * The primary trade first, then the others in the trades' own order.
     *
     * @return list<array{id: string, slug: string, name: string, icon: string, is_primary: bool}>
     */
    private static function trades(Provider $provider): array
    {
        $isPrimary = function (Trade $trade): bool {
            $pivot = $trade->getRelationValue('pivot');

            return $pivot instanceof Pivot && (bool) $pivot->getAttribute('is_primary');
        };

        return array_values($provider->trades
            ->sortBy(fn (Trade $trade): array => [$isPrimary($trade) ? 0 : 1, $trade->sort_order, $trade->id])
            ->map(fn (Trade $trade): array => [
                'id' => $trade->id,
                'slug' => $trade->slug,
                'name' => $trade->name,
                'icon' => $trade->icon,
                'is_primary' => $isPrimary($trade),
            ])
            ->all());
    }

    /**
     * Pounds and piasters as a decimal string, never a float (invariant 3).
     *
     * @return array{amount: string, currency: string}|null
     */
    private static function money(?Money $money): ?array
    {
        return $money instanceof Money
            ? ['amount' => (string) $money->getAmount(), 'currency' => $money->getCurrency()->getCurrencyCode()]
            : null;
    }
}
