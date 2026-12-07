<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Requests;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Enums\RequestStatus;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Http\Resources\V1\Geography\LocationFields;
use App\Http\Resources\V1\Identity\PublicProfileFields;
use App\Http\Resources\V1\Media\MediaResource;
use Brick\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A request. Everyone it is shown to reads what is asked, where (the pin rounded to about 100 m),
 * the budget, the photos, who asks (a name, a picture, since when: never their id, email or
 * number) and `my_reply`, their own reply. Its owner also reads the exact pin, the counts,
 * whether reports hid it, what they may do next and, on the request's own page, every reply.
 *
 * @property ServiceRequest $resource
 */
final class RequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $viewer = $viewer instanceof User ? $viewer : null;
        $item = $this->resource;
        $own = $item->isOwnedBy($viewer);
        $budget = $item->budget;
        $owner = $item->user;

        return [
            'id' => $item->id,
            'area' => $item->area->value,
            'trade' => $item->trade_id !== null ? ['id' => $item->trade_id, 'name' => $item->trade?->name] : null,
            'place_category' => $item->place_category_id !== null ? ['id' => $item->place_category_id, 'name' => $item->placeCategory?->name] : null,
            'body' => $item->body,
            'budget' => $budget instanceof Money ? ['amount' => (string) $budget->getAmount(), 'currency' => $budget->getCurrency()->getCurrencyCode()] : null,
            'district' => $item->district_id !== null ? ['id' => $item->district_id, 'name' => $item->district?->name] : null,
            'location' => LocationFields::of($item->location, $own),
            'status' => $this->status()->value,
            'expires_at' => $item->expires_at->toIso8601ZuluString(),
            'photos' => MediaResource::listOf($item, ServiceRequest::PHOTOS),
            'requester' => $owner instanceof User ? PublicProfileFields::of($owner) : null,
            'mine' => $own,
            'created_at' => $item->created_at?->toIso8601ZuluString(),
            ...($own ? $this->ownerFields($viewer) : $this->readerFields($viewer)),
        ];
    }

    /**
     * A request past its expiry reads as expired even before the hourly job says so.
     */
    private function status(): RequestStatus
    {
        return $this->resource->status === RequestStatus::Open && ! $this->resource->isOpen()
            ? RequestStatus::Expired
            : $this->resource->status;
    }

    /**
     * @return array<string, mixed>
     */
    private function ownerFields(?User $viewer): array
    {
        $item = $this->resource;

        return [
            'replies_count' => $item->replies_count,
            'views_count' => $item->views_count,
            'closed_at' => $item->closed_at?->toIso8601ZuluString(),
            // Hidden after reports, until a moderator looks: nobody else reads it meanwhile.
            'hidden' => $item->isHidden(),
            'allowed_actions' => $item->status === RequestStatus::Open ? ['close'] : [],
            // Loaded on the request's own page only.
            ...($item->relationLoaded('replies')
                ? ['replies' => $item->replies->map(fn (RequestReply $reply): array => RequestReplyResource::fields($reply, $viewer, $item->place_category_id))->values()->all()]
                : []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function readerFields(?User $viewer): array
    {
        $item = $this->resource;
        // The lists and the page load the reader's own reply only.
        $reply = $item->relationLoaded('replies') ? $item->replies->firstWhere('user_id', $viewer?->id) : null;
        $match = $item->relationLoaded('matches') ? $item->matches->firstWhere('user_id', $viewer?->id) : null;

        return [
            'my_reply' => $reply instanceof RequestReply ? RequestReplyResource::fields($reply, $viewer, $item->place_category_id) : null,
            ...($match instanceof RequestMatch ? ['matched_at' => $match->matched_at->toIso8601ZuluString(), 'new' => $match->seen_at === null] : []),
        ];
    }
}
