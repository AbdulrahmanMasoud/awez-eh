<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Events;

use App\Domains\Moderation\Events\ContentStatusChanged;

/**
 * A used item moved from one status to another (ChangeUsedItemStatus). One final class per action,
 * so listeners subscribe to what they care about. Ids, never models: listeners read fresh rows.
 */
abstract class UsedItemStatusChanged extends ContentStatusChanged {}
