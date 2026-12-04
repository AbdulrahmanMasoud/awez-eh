<?php

declare(strict_types=1);

namespace App\Domains\Media\Support;

/**
 * What ArrangeCollection did to a collection: whether its files changed at all (added, removed or
 * moved), and whether new ones were added. A new photo needs a moderator; a removed one does not.
 */
final readonly class ArrangedCollection
{
    public function __construct(
        public bool $changed,
        public bool $added,
    ) {}
}
