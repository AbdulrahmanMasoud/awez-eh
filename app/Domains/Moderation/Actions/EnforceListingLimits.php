<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Contracts\ModeratedContent;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Moderation\Exceptions\TooManyActiveListings;
use App\Domains\Moderation\Exceptions\TooManyNewListings;
use App\Domains\Moderation\Support\ContentStatusMachine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

/**
 * The limits on what one account lists of a kind, the same rule for every kind that has them
 * (properties, used items): how many listings are not closed (drafts and rejected ones count),
 * and how many were created in the last 24 hours, rolling. The numbers are the owning domain's
 * settings. Called inside the transaction that creates the listing: the account's row is locked
 * first, so two requests at once cannot pass a limit together.
 */
final readonly class EnforceListingLimits
{
    private const int DAY_IN_HOURS = 24;

    public function __construct(private ContentStatusMachine $machine) {}

    /**
     * @param  class-string<Model&ModeratedContent>  $kind  A model with `user_id`, `status` and `created_at`.
     */
    public function handle(User $owner, string $kind, int $activeLimit, int $newPerDayLimit): void
    {
        User::query()->whereKey($owner->id)->lockForUpdate()->first();

        $closed = array_values(array_filter(ContentStatus::cases(), $this->machine->isTerminal(...)));

        $active = $kind::query()->where('user_id', $owner->id)->whereNotIn('status', $closed)->count();

        if ($active >= $activeLimit) {
            throw new TooManyActiveListings($activeLimit);
        }

        $today = $kind::query()->where('user_id', $owner->id)->where('created_at', '>', Date::now()->subHours(self::DAY_IN_HOURS))->count();

        if ($today >= $newPerDayLimit) {
            throw new TooManyNewListings($newPerDayLimit);
        }
    }
}
