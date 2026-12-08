<?php

declare(strict_types=1);

namespace App\Domains\Web\Data;

use Spatie\LaravelData\Data;

/**
 * Where a share page sends its visitor once the website draws the listing itself: the
 * listing's address there. Only ever made for a published listing.
 */
final class ShareRedirect extends Data
{
    public function __construct(
        public readonly string $url,
    ) {}
}
