<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Data\NewBooking;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\Blocks;
use App\Domains\Moderation\Exceptions\ActionNotAllowed;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Services\Models\Provider;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * A resident books a published craftsman's visit: when, where (seen by the craftsman only once
 * they confirm), what for, and the reply to a request it follows, if it follows one. The
 * craftsman's account is the counterpart. With a block between the two, whoever blocked, the
 * craftsman is not there for the resident. Nobody books themselves.
 */
final readonly class BookVisit
{
    public function __construct(private OpenBooking $openBooking) {}

    public function handle(User $resident, Provider $provider, NewBooking $data): Booking
    {
        $craftsman = $provider->user;

        if (! $provider->contentState()->status->isPublic() || ! $craftsman instanceof User || ! $craftsman->isActive()) {
            throw new ModelNotFoundException()->setModel(Provider::class, [$provider->id]);
        }

        if ($craftsman->id === $resident->id) {
            throw new ActionNotAllowed([]);
        }

        if (Blocks::between($craftsman->id, $resident->id)) {
            throw new ModelNotFoundException()->setModel(Provider::class, [$provider->id]);
        }

        if ($data->requestReplyId !== null && ! $this->isReplyToResident($data->requestReplyId, $craftsman, $resident)) {
            throw ValidationException::withMessages(['request_reply_id' => [__('validation.exists', ['attribute' => __('bookings.attributes.request_reply_id')])]]);
        }

        return $this->openBooking->handle($resident, $provider, $craftsman, $data);
    }

    /** The reply is this craftsman's, to a request of this resident, and still shown. */
    private function isReplyToResident(string $replyId, User $craftsman, User $resident): bool
    {
        return RequestReply::query()
            ->whereKey($replyId)
            ->where('user_id', $craftsman->id)
            ->whereNull('hidden_at')
            ->whereRelation('request', 'user_id', $resident->id)
            ->exists();
    }
}
