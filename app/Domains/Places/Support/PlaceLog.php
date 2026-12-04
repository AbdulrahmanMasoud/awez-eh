<?php

declare(strict_types=1);

namespace App\Domains\Places\Support;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Places\Models\Place;

/**
 * What admins do to a place beside reviewing it, in the admin activity log: data entry adds and
 * edits places nobody owns yet, their hours, items and offers; moderators decide claims. An
 * owner's own changes of hours, items and offers are not logged: they are not reviewed either.
 */
final class PlaceLog
{
    public const string ADDED = 'place_added';

    public const string EDITED = 'place_edited';

    public const string HOURS_SET = 'place_hours_set';

    public const string ITEM_CREATED = 'place_item_created';

    public const string ITEM_UPDATED = 'place_item_updated';

    public const string ITEM_DELETED = 'place_item_deleted';

    public const string ITEMS_REORDERED = 'place_items_reordered';

    public const string OFFER_CREATED = 'place_offer_created';

    public const string OFFER_UPDATED = 'place_offer_updated';

    public const string OFFER_DELETED = 'place_offer_deleted';

    public const string CLAIM_REQUESTED = 'place_claim_requested';

    public const string CLAIM_APPROVED = 'place_claim_approved';

    public const string CLAIM_REJECTED = 'place_claim_rejected';

    public const string CLAIM_PROOF_DELETED = 'place_claim_proof_deleted';

    /**
     * Logs a change made by someone who is not the place's owner: an admin, in the panel.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public static function byAdmin(string $event, Place $place, User $by, array $before = [], array $after = []): void
    {
        if ($place->isOwnedBy($by)) {
            return;
        }

        AdminLog::record($event, $place, $by, before: $before, after: $after);
    }
}
