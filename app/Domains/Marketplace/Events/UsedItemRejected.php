<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Events;

/**
 * A moderator refused it, with a reason.
 */
final class UsedItemRejected extends UsedItemStatusChanged {}
