<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Events;

/**
 * A moderator took it off the public list, with a reason.
 */
final class UsedItemTakenDown extends UsedItemStatusChanged {}
