<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Support;

/**
 * The "edited while published" rule, configured by each domain: the fields whose change keeps
 * published content public (a property's price; a craftsman's prices and radius). Any other
 * field, or a new file, needs a moderator again; removing or reordering files never does
 * (DECISIONS 108). Pure.
 */
final readonly class ContentEditPolicy
{
    /**
     * @param  list<string>  $keepsPublic
     */
    public function __construct(private array $keepsPublic) {}

    public function needsReview(ContentEdit $edit): bool
    {
        return $edit->filesAdded || array_diff($edit->fields, $this->keepsPublic) !== [];
    }
}
