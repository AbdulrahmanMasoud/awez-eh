<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Support;

/**
 * What the API reads beside a used item to show it, eager-loaded in one place: its photos, its
 * district, and its seller with the seller's picture.
 */
final class UsedItemRelations
{
    /** @var list<string> */
    public const array SHOWN = ['media', 'district', 'user.media'];
}
