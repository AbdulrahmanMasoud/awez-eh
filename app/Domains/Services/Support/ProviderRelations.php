<?php

declare(strict_types=1);

namespace App\Domains\Services\Support;

/**
 * What the API reads beside a craftsman's profile to show it, eager-loaded in one place: photos,
 * district, trades, price list, and the account (for "member since").
 */
final class ProviderRelations
{
    /** @var list<string> */
    public const array SHOWN = ['media', 'district', 'trades', 'prices', 'user'];
}
