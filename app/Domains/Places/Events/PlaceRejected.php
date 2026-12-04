<?php

declare(strict_types=1);

namespace App\Domains\Places\Events;

/**
 * A moderator refused it while it waited for review.
 */
final class PlaceRejected extends PlaceStatusChanged {}
