<?php

declare(strict_types=1);

namespace App\Domains\RealEstate\Events;

use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Moderation\Events\ContentStatusChanged;

/**
 * A property moved from one status to another (ChangePropertyStatus). One final class per action,
 * so listeners subscribe to what they care about. Ids, never models: listeners read fresh rows.
 */
abstract class PropertyStatusChanged extends ContentStatusChanged
{
    public readonly string $propertyId;

    final public function __construct(string $contentId, ContentAction $action, ContentStatus $from, ContentStatus $to, ?string $reason = null)
    {
        parent::__construct($contentId, $action, $from, $to, $reason);

        $this->propertyId = $contentId;
    }
}
