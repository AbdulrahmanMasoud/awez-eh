<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Reviews;

use App\Domains\Identity\Models\User;
use App\Domains\Reviews\Models\Review;
use App\Domains\Reviews\Settings\ReviewsSettings;
use App\Domains\Reviews\Support\ReviewerName;
use App\Domains\Services\Models\Provider;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Date;

/**
 * A review as everyone reads it. The reviewer is a first name and an initial, never an account
 * id, a full name or a picture. Its writer also reads whether it is hidden and whether it can
 * still be edited; the craftsman it is about, whether it can still be answered.
 *
 * @property Review $resource
 */
final class ReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user('sanctum');
        $review = $this->resource;
        $provider = $review->reviewable;
        $mine = $viewer instanceof User && $review->reviewer_id === $viewer->id;
        $aboutMe = $viewer instanceof User && $provider instanceof Provider && $provider->user_id === $viewer->id;

        return [
            'id' => $review->id,
            'provider_id' => $review->reviewable_id,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'reviewer' => ['name' => ReviewerName::short($review->reviewer->name ?? '')],
            'reply' => $review->reply === null ? null : ['body' => $review->reply, 'at' => $review->replied_at?->toIso8601ZuluString()],
            'edited' => $review->edited_at !== null,
            'created_at' => $review->created_at?->toIso8601ZuluString(),
            ...($mine ? [
                'is_hidden' => $review->is_hidden,
                'can_edit' => $review->created_at !== null
                    && Date::now()->lessThanOrEqualTo($review->created_at->addHours(resolve(ReviewsSettings::class)->edit_within_hours)),
            ] : []),
            ...($aboutMe ? ['can_reply' => $review->reply === null && ! $review->is_hidden] : []),
        ];
    }
}
