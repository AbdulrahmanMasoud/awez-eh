<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Requests;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Models\Place;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Services\Models\Provider;
use App\Http\Resources\V1\Identity\PublicProfileFields;
use Brick\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A reply to a request, as its author and the request's owner see it (nobody else is ever sent
 * one). Of the replier there is a name, a picture, and their published craftsman's profile or
 * place to open, and their account's id, which blocking and reporting need: never their email or
 * number. Contact happens through that profile
 * or through chat.
 *
 * @property RequestReply $resource
 */
final class RequestReplyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        return self::fields(
            $this->resource,
            $viewer instanceof User ? $viewer : null,
            $this->resource->relationLoaded('request') ? $this->resource->request?->place_category_id : null,
        );
    }

    /**
     * @param  string|null  $placeCategoryId  The category the request asks for, to show the replier's place of that category first.
     * @return array<string, mixed>
     */
    public static function fields(RequestReply $reply, ?User $viewer, ?string $placeCategoryId = null): array
    {
        $price = $reply->offered_price;
        $replier = $reply->user;

        return [
            'id' => $reply->id,
            'request_id' => $reply->request_id,
            'body' => $reply->body,
            'offered_price' => $price instanceof Money ? ['amount' => (string) $price->getAmount(), 'currency' => $price->getCurrency()->getCurrencyCode()] : null,
            'mine' => $mine = $viewer instanceof User && $reply->user_id === $viewer->id,
            // Its author alone is told that reports or a moderator hid it from the request's owner.
            ...($mine ? ['hidden' => $reply->isHidden()] : []),
            'replier' => $replier instanceof User ? self::replier($replier, $placeCategoryId) : null,
            'created_at' => $reply->created_at?->toIso8601ZuluString(),
            'updated_at' => $reply->updated_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function replier(User $replier, ?string $placeCategoryId): array
    {
        $provider = $replier->provider;
        $provider = $provider instanceof Provider && $provider->contentState()->status->isPublic() ? $provider : null;

        $places = $replier->places->filter(fn (Place $place): bool => $place->contentState()->status->isPublic())->sortBy('id');
        // The place that answers the request's category first, else the account's oldest.
        $place = ($placeCategoryId !== null ? $places->firstWhere('place_category_id', $placeCategoryId) : null) ?? $places->first();

        return [
            ...PublicProfileFields::of($replier),
            'provider' => $provider instanceof Provider ? ['id' => $provider->id, 'display_name' => $provider->display_name, 'verified' => $provider->isVerified()] : null,
            'place' => $place instanceof Place ? ['id' => $place->id, 'name' => $place->name] : null,
        ];
    }
}
