<?php

declare(strict_types=1);

namespace App\Domains\Requests\Support;

/**
 * What a request's API resource reads, eager-loaded by every list.
 */
final class RequestRelations
{
    /** @var list<string> */
    public const array SHOWN = ['media', 'district', 'trade', 'placeCategory', 'user.media'];

    /** What a reply's resource reads of its replier: their craftsman's profile and their places. */
    public const array REPLIER = ['user.media', 'user.provider', 'user.places'];
}
